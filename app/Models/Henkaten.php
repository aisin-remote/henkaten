<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class Henkaten extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'henkatens';
    
    protected $guarded = ['id'];

    public const CATEGORIES = ['Safety Issue', 'Productivity Issue', 'Cost Issue', 'Quality Issue', 'Other'];

    protected $casts = ['categories' => 'array', 'henkaten_tables' => 'array'];

    public function reference()
    {
        return $this->hasOne(HenkatenReference::class);
    }

    public function getCaseNumberAttribute(): ?string
    {
        return $this->exists || $this->relationLoaded('reference') ? $this->reference?->case_number : null;
    }

    public function getMachineLabelAttribute(): ?string
    {
        $reference = $this->exists || $this->relationLoaded('reference') ? $this->reference : null;

        return $reference?->machine_id ? $reference->machine_code.' · '.$reference->machine_name : null;
    }

    public function categoryNames(): array
    {
        return $this->categories ?: array_values(array_filter([$this->attributes['category'] ?? null]));
    }

    public function getCategoryAttribute($value): ?string
    {
        return $this->categories ? implode(', ', $this->categories) : $value;
    }

    public function tableSelections(): \Illuminate\Support\Collection
    {
        if ($this->henkaten_tables) {
            return collect($this->henkaten_tables);
        }

        $table = $this->relationLoaded('henkatenManagement') || $this->henkaten_management_id
            ? $this->henkatenManagement : null;

        return collect($table ? [$table->only(['id', 'table_no', 'henkaten_item'])] : []);
    }

    public function getTableNumbersAttribute(): string
    {
        return $this->tableSelections()->pluck('table_no')->filter()->unique()->implode(', ');
    }

    public function troubleshoot()
    {
        return $this->hasOne(Troubleshoot::class);
    }

    public function troubleshoots()
    {
        return $this->hasMany(Troubleshoot::class);
    }

    public function manPeriod()
    {
        return $this->hasOne(HenkatenManPeriod::class);
    }

    public function scopePendingThisMonth($query, Carbon $at)
    {
        return $query->whereBetween('date', [$at->copy()->startOfMonth(), $at])
            ->where(fn ($pending) => $pending->whereDoesntHave('troubleshoot')
                ->orWhereDoesntHave('approval', fn ($approval) => $approval->lengkap()));
    }

    // A stale is_done flag must not close a handled case before Leader approval.
    // MAN follows its own period. Later approval stages do not prolong a STOP.
    public function scopeAwaitingLineApproval($query)
    {
        return $query->where('4M', '!=', 'man')->whereHas('troubleshoot')
            ->whereDoesntHave('approval', fn ($approval) => $approval->leaderSigned());
    }

    public function scopeOperationallyOpen($query, $at = null)
    {
        $at ??= now();
        return $query->where('date', '<=', $at)->where(fn ($open) => $open
            ->where(fn ($legacy) => $legacy->where('is_done', '0')->whereDoesntHave('manPeriod'))
            ->orWhere(fn ($pending) => $pending->awaitingLineApproval())
            ->orWhereHas('manPeriod', fn ($period) => $period->activeAt($at)));
    }

    public function operatorReplacements()
    {
        return $this->troubleshoots()
            ->where(fn ($query) => $query->whereNotNull('employee_before_id')->orWhereNotNull('employee_after_id')
                ->orWhereNotNull('pic_after_id'))
            ->with(['manBefore:id,name,npk', 'manAfter:id,name,npk', 'picBefore:id,name,npk', 'picAfter:id,name,npk']);
    }

    public function isHandledMan(): bool
    {
        return strtolower((string) $this->{'4M'}) === 'man' && $this->troubleshoot !== null;
    }

    public function shift()
    {
        return $this->belongsTo(Shift::class);
    }
    
    public function line()
    {
        return $this->belongsTo(Line::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
    
    public function henkatenManagement()
    {
        return $this->belongsTo(HenkatenManagement::class)->withTrashed();
    }

    public function approval()
    {
        return $this->hasOne(Approval::class);
    }

    public function qualityInspection()
    {
        return $this->hasOne(HenkatenQualityInspection::class, 'henkaten_id');
    }

    public function isLegacyApproval(): bool
    {
        return (bool) $this->getRelationValue('approval')?->is_legacy;
    }

    public function qualitySummary(): array
    {
        $qi = $this->relationLoaded('qualityInspection') ? $this->qualityInspection : $this->qualityInspection()->first();
        $ts = $this->relationLoaded('troubleshoot') ? $this->troubleshoot : null;
        $approval = $this->relationLoaded('approval') ? $this->getRelation('approval') : $this->approval()->first();
        $originName = $this->line?->origin?->name;
        $legacy = (bool) $approval?->is_legacy;

        if ($qi) {
            $state = $qi->status;
            $isCrossPlant = $qi->isCrossPlantAllowed();

            return [
                'source' => 'quality_table',
                'state' => $state,
                'inspection_report' => $qi->inspection_report,
                'part' => $qi->part,
                'before_treatment' => $qi->before_treatment,
                'after_treatment' => $qi->after_treatment,
                'pic_quality' => $qi->pic_quality,
                'approved_by' => $qi->approved_by,
                'approved_at' => $qi->approved_at,
                'inspected_by' => $qi->inspected_by,
                'inspected_at' => $qi->inspected_at,
                'notes' => $qi->notes,
                'judgement_scope' => $qi->judgement_scope,
                'is_cross_plant_allowed' => $isCrossPlant,
                'is_plant_only' => ! $isCrossPlant,
                'origin_name' => $originName,
                'badge_label' => HenkatenQualityInspection::scopeBadgeLabel($state, $originName),
            ];
        }

        if ($legacy) {
            return [
                'source' => 'legacy',
                'state' => 'legacy',
                'inspection_report' => $ts?->inspection_report,
                'part' => $ts?->part,
                'before_treatment' => $ts?->before_treatment,
                'after_treatment' => $ts?->after_treatment,
                'pic_quality' => $ts?->pic_quality,
                'approved_by' => null,
                'approved_at' => null,
                'inspected_by' => null,
                'inspected_at' => null,
                'notes' => null,
                'judgement_scope' => null,
                'is_cross_plant_allowed' => false,
                'is_plant_only' => false,
                'origin_name' => $originName,
                'badge_label' => HenkatenQualityInspection::scopeBadgeLabel('legacy', $originName),
            ];
        }

        return [
            'source' => 'pending',
            'state' => HenkatenQualityInspection::STATUS_PENDING,
            'inspection_report' => null,
            'part' => null,
            'before_treatment' => null,
            'after_treatment' => null,
            'pic_quality' => null,
            'approved_by' => null,
            'approved_at' => null,
            'inspected_by' => null,
            'inspected_at' => null,
            'notes' => null,
            'judgement_scope' => HenkatenQualityInspection::SCOPE_PLANT_ONLY,
            'is_cross_plant_allowed' => false,
            'is_plant_only' => true,
            'origin_name' => $originName,
            'badge_label' => HenkatenQualityInspection::scopeBadgeLabel(HenkatenQualityInspection::STATUS_PENDING, $originName),
        ];
    }

    public function scopeNeedsQualityAction($query)
    {
        return $query->whereDoesntHave('approval', fn ($a) => $a->where('is_legacy', true))
            ->where(function ($q) {
                $q->whereDoesntHave('qualityInspection')
                    ->orWhereHas('qualityInspection', fn ($qi) => $qi->where('status', HenkatenQualityInspection::STATUS_PENDING));
            });
    }

    public function scopeWithReportStatus(Builder $query): Builder
    {
        return $query->withExists([
            'troubleshoot as sudah_ditangani',
            'approval as approval_lengkap' => fn ($approval) => $approval->lengkap(),
        ]);
    }

    public static function reportStatusLabel(bool $approvalComplete, bool $handled): string
    {
        return $approvalComplete ? 'Selesai' : ($handled ? 'Menunggu approval' : 'Menunggu troubleshoot');
    }

    public function scopeVisibleOnLine($query, Carbon $at)
    {
        return $query->where(fn ($cases) => $cases->visibleDuringShift($at)
            ->orWhere(fn ($pending) => $pending->pendingThisMonth($at)));
    }

    public function scopeVisibleDuringShift($query, ?Carbon $at = null)
    {
        $at ??= Carbon::now();
        $shift = Shift::currentProductionAt($at);
        $start = $shift
            ? Carbon::parse(explode(':', $shift->occurrenceKey($at))[0].' '.$shift->time_start)
            : $at->copy()->startOfDay();

        return $query->where('date', '<=', $at)
            ->where(function ($query) use ($start, $at) {
                $query->where('is_done', '0')
                    ->orWhere(fn ($pending) => $pending->awaitingLineApproval())
                    ->orWhereHas('manPeriod', fn ($period) => $period->activeAt($at))
                    ->orWhere(function ($done) use ($start, $at) {
                        // Kasus lama yang baru selesai tetap menjadi konteks status shift ini.
                        $done->where('is_done', '1')
                            ->where(fn ($recent) => $recent->whereBetween('date', [$start, $at])
                                ->orWhereBetween('updated_at', [$start, $at]));
                    });
            });
    }

    public function scopeNeedsActionFor($query, string $role)
    {
        $missing = fn ($q, $column) => $q->where(fn ($q) => $q->whereNull($column)->orWhereIn($column, ['', '0']));
        $signed = fn ($q, $column) => $q->whereNotNull($column)->whereNotIn($column, ['', '0']);

        return match ($role) {
            'JP' => $query->where(function ($actions) use ($missing) {
                // 1) Belum ditangani (troubleshoot produksi)
                $actions->where(fn ($q) => $q->where('is_done', '0')->whereDoesntHave('troubleshoot'))
                    // 2) Kasus baru sudah ditangani tetapi belum di-approve JP
                    ->orWhere(fn ($q) => $q->whereHas('troubleshoot')
                        ->whereDoesntHave('approval', fn ($a) => $a->where('is_legacy', true))
                        ->where(fn ($a) => $a->whereDoesntHave('approval')
                            ->orWhereHas('approval', fn ($row) => $missing($row, 'jp'))))
                    // 3) Kasus baru yang belum selesai Quality Inspection / Approval (sementara JP)
                    ->orWhere(fn ($q) => $q->needsQualityAction());
            }),
            'LDR' => $query->where(function ($actions) use ($missing, $signed) {
                // 1) Belum ditangani (troubleshoot produksi)
                $actions->where(fn ($q) => $q->where('is_done', '0')->whereDoesntHave('troubleshoot'))
                    // 2) Legacy: menunggu approval Leader
                    ->orWhere(fn ($q) => $q->whereHas('troubleshoot')
                        ->whereHas('approval', fn ($a) => $missing($a->where('is_legacy', true), 'ldr')))
                    // 3) Kasus baru: sudah di-approve JP, menunggu tanda "Mengetahui" LDR
                    ->orWhere(fn ($q) => $q->whereHas('approval', fn ($a) => $missing($signed($a->where('is_legacy', false), 'jp'), 'ldr')));
            }),
            'SPV' => $query->where(function ($actions) use ($missing, $signed) {
                // Legacy: menunggu approval Supervisor setelah Leader
                $actions->where(fn ($q) => $q->whereHas('troubleshoot')
                    ->whereHas('approval', fn ($a) => $missing($signed($a->where('is_legacy', true), 'ldr'), 'spv')))
                    // Kasus baru: sudah di-approve JP, menunggu tanda "Mengetahui" SPV
                    ->orWhereHas('approval', fn ($a) => $missing($signed($a->where('is_legacy', false), 'jp'), 'spv'));
            }),
            'MGR' => $query->where(function ($actions) use ($missing, $signed) {
                // Legacy: menunggu approval Manager setelah Leader + Supervisor
                $actions->where(fn ($q) => $q->whereHas('troubleshoot')
                    ->whereHas('approval', fn ($a) => $missing($signed($signed($a->where('is_legacy', true), 'ldr'), 'spv'), 'mgr')))
                    // Kasus baru: sudah di-approve JP, menunggu tanda "Mengetahui" MGR (diprioritaskan bypass Quality)
                    ->orWhereHas('approval', fn ($a) => $missing($signed($a->where('is_legacy', false), 'jp'), 'mgr'));
            }),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * Bahan meeting pagi: abnormality sejak kemarin, dikelompokkan per shift.
     *
     * Rapat pagi membahas "ada apa semalam / kemarin", jadi jendelanya mulai
     * kemarin pukul 00:00 — itu mencakup tiga shift kemarin DAN shift malam
     * yang baru berakhir pagi ini. Volumenya memang segitu: rata-rata 1–5
     * kejadian per plant per hari, puncaknya 17.
     *
     * Dikelompokkan lewat Shift::occurrenceKey(), bukan tanggal kejadian.
     * Shift 3 berjalan melewati tengah malam; kalau dikunci ke tanggal, satu
     * shift yang sama terbelah jadi dua kelompok.
     *
     * Status tiap baris memakai Approval::lengkap() lewat withExists — aturan
     * "sudah beres" cuma boleh hidup di satu tempat.
     */
    public static function bahanMeeting($originId, ?\Carbon\Carbon $sejak = null)
    {
        $sejak ??= \Carbon\Carbon::yesterday();

        // troubleshoot & henkatenManagement ikut dimuat: kartunya merender modal
        // detail untuk tiap baris, dan tanpa ini jadi N+1
        $incidents = static::with(['line.origin:id,name', 'shift', 'troubleshoot', 'henkatenManagement', 'reference', 'approval', 'qualityInspection'])
            ->withExists([
                'troubleshoot as sudah_ditangani',
                'approval as approval_lengkap' => fn ($q) => $q->lengkap(),
            ])
            ->where('date', '>=', $sejak)
            ->whereHas('line', fn ($q) => $q->where('origin_id', $originId))
            ->orderByDesc('date')
            ->get();

        $incidents->where('4M', 'man')->load('manPeriod');
        $incidents->filter->isHandledMan()->load('operatorReplacements');

        return $incidents->groupBy(fn ($h) => $h->shift
            ? $h->shift->occurrenceKey(\Carbon\Carbon::parse($h->date))
            : \Carbon\Carbon::parse($h->date)->toDateString() . ':tanpa-shift');
    }

    /**
     * Abnormality yang sudah pernah terjadi lebih dari sekali di satu line,
     * beserta penanganan terakhir yang tercatat untuknya.
     *
     * Henkaten gunanya mencegah hal yang sama terulang, tapi tidak ada satu
     * pun tempat di sistem ini yang bilang "ini yang ke sekian". Di produksi
     * ada 202 kombinasi line+abnormality yang berulang; yang terbanyak 8 kali.
     *
     * Dikelompokkan per 4M karena modal pelaporannya juga per 4M. Kuncinya
     * dinormalkan: collation MySQL memang sudah case-insensitive, sqlite
     * tidak — ditulis eksplisit supaya keduanya sama.
     */
    public static function berulangDiLine($lineId, int $minimal = 2, int $teratas = 3)
    {
        // ponytail: cocok persis (setelah lower+trim), bukan kemiripan. Di
        // MA007 "Leak general NG" dan "9TM leak general NG" jadi dua baris
        // padahal mungkin satu masalah. Kalau itu mulai mengganggu, naikkan ke
        // FULLTEXT MATCH..AGAINST — bukan Levenshtein di PHP atas 696 baris.
        $kunci = 'LOWER(TRIM(abnormality))';

        $ringkas = static::where('line_id', $lineId)
            ->whereNotNull('abnormality')
            ->where('abnormality', '<>', '')
            ->selectRaw("`4M` as jenis, {$kunci} as kunci, COUNT(*) as jumlah, MAX(abnormality) as teks, MAX(`date`) as terakhir")
            ->groupBy('jenis', 'kunci')
            ->havingRaw('COUNT(*) >= ?', [$minimal])
            ->orderByDesc('jumlah')
            // Pemutus seri: yang paling baru menang. Tanpa ini urutan dua baris
            // berjumlah sama ditentukan database dan bisa berganti tiap muat —
            // menyusahkan justru setelah daftarnya dipotong tiga teratas.
            ->orderByDesc('terakhir')
            ->get();

        if ($ringkas->isEmpty()) {
            return collect();
        }

        /*
         * Dipotong per 4M, bukan atas seluruh hasil: panel di modal hanya
         * menampilkan satu jenis, dan pemotongan global bisa menyisakan nol
         * baris untuk jenis yang sedang dibuka.
         *
         * Dipotong SEBELUM kueri penanganan supaya yang tidak ditampilkan tidak
         * ikut diambil.
         */
        $ringkas = $ringkas->groupBy('jenis')->map->take($teratas)->flatten(1);

        $cap = fn ($henkaten) => $henkaten->{'4M'} . '|' . mb_strtolower(trim($henkaten->abnormality));

        // Penanganan terakhir yang benar-benar ADA: kejadian terbaru belum
        // tentu sudah di-troubleshoot, jadi tidak bisa ambil yang paling baru
        // lalu berharap isinya terisi.
        $penanganan = static::where('line_id', $lineId)
            ->whereHas('troubleshoot')
            ->whereIn(DB::raw($kunci), $ringkas->pluck('kunci'))
            ->with('troubleshoot:id,henkaten_id,troubleshoot')
            ->latest('date')
            ->get(['id', '4M', 'abnormality', 'date'])
            ->unique($cap)
            ->keyBy($cap);

        return $ringkas->map(fn ($baris) => [
            'jenis' => $baris->jenis,
            'teks' => $baris->teks,
            'jumlah' => (int) $baris->jumlah,
            'terakhir' => $baris->terakhir,
            'solusi' => $penanganan->get($baris->jenis . '|' . $baris->kunci)?->troubleshoot?->troubleshoot,
        ])->groupBy('jenis');
    }
}
