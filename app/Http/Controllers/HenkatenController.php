<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\Line;
use App\Models\User;
use App\Models\Pivot;
use App\Models\Shift;
use App\Models\Origin;
use App\Models\Approval;
use App\Models\Employee;
use App\Models\Henkaten;
use App\Models\PicActive;
use App\Models\HenkatenMan;
use App\Models\Troubleshoot;
use Illuminate\Http\Request;
use App\Models\EmployeeActive;
use App\Models\HenkatenMethod;
use PhpMqtt\Client\MqttClient;
use App\Exports\HenkatenExport;
use App\Models\HenkatenMachine;
use App\Models\HenkatenMaterial;
use App\Models\HenkatenManagement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\WhatsAppDelivery;
use App\Services\DashboardNotifier;
use App\Services\LineStatusService;
use App\Services\WhatsAppMessage;
use App\Services\WhatsAppGroups;
use App\Services\HenkatenNumber;
use App\Models\Machine;
use App\Services\WeeklyPlanningRotation;
use PhpMqtt\Client\ConnectionSettings;
use App\Imports\HenkatenManagementImport;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class HenkatenController extends Controller
{
    public function __construct(
        private DashboardNotifier $dashboardNotifier,
        private LineStatusService $lineStatuses
    ) {
    }

    public function mqttConnect($topic, $message)
    {
        $server   = '172.18.3.70';
        $port     = 1883;
        $clientId = '1234';
        // $username = 'fabian';
        // $password = '1234';
        $clean_session = false;
        $mqtt_version = MqttClient::MQTT_3_1_1;

        $connectionSettings = (new ConnectionSettings())
            // ->setUsername($username)
            // ->setPassword($password)
            ->setKeepAliveInterval(600)
            ->setConnectTimeout(10)
            ->setLastWillTopic('test')
            ->setLastWillMessage('client disconnect')
            ->setLastWillQualityOfService(1);

        $mqtt = new MqttClient($server, $port, $clientId, $mqtt_version);

        try {
            $mqtt->connect($connectionSettings, $clean_session);

            $mqtt->publish(
                // topic
                $topic,
                // payload
                json_encode($message),
                // qos
                0,
                // retain
                false
            );
            sleep(1);
        } catch (\Exception $e) {
            // Handle the exception appropriately
            echo "Exception: " . $e->getMessage() . "\n";
        } finally {
            $mqtt->disconnect();
        }
    }
    
    public function pushData($is_updated)
    {
        $this->dashboardNotifier->afterCommit((bool) $is_updated);
    }

    public function storeHenkaten(Request $request)
    {
        $type = $request->planned ? 'planned' : 'unplanned';

        /*
         * Rentang tanggal datang dari daterangepicker sebagai "m/d/Y - m/d/Y".
         *
         * Dijaga, bukan langsung diurai: kolomnya kolom teks biasa, jadi bisa
         * terkirim kosong atau diketik tangan. Sebelum ini Carbon langsung
         * melempar InvalidFormatException dan pemakai dapat halaman error,
         * bukan pesan yang bisa ditindaklanjuti.
         *
         * Pakai ?: bukan ??, karena kolom yang tidak diisi terkirim sebagai
         * string kosong — bukan null — sehingga ?? tidak pernah beralih.
         */
        $dateRange = trim((string) ($request->planned ?: $request->unplanned));
        $dates = array_map('trim', explode(' - ', $dateRange));

        if (count($dates) !== 2 || $dates[0] === '' || $dates[1] === '') {
            return redirect()
                ->back()
                ->with('error', 'Belum memilih rentang tanggal!');
        }

        try {
            $startDate = Carbon::createFromFormat('m/d/Y', $dates[0])->format('Y-m-d');
            $endDate = Carbon::createFromFormat('m/d/Y', $dates[1])->format('Y-m-d');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', 'Format tanggal tidak dikenali. Pilih ulang lewat kalender.');
        }

        // get origin id
        if(json_decode(auth()->user()->origin_id)){
            if(count(json_decode(auth()->user()->origin_id)) == 1){
                $empOrigin = json_decode(auth()->user()->origin_id)[0];
            }else{
                $empOrigin = $request->origin;
            }
        }else{
            $empOrigin = $request->origin ? $request->origin : auth()->user()->origin_id;
        }
        
        abort_unless(in_array($empOrigin, auth()->user()->activeOriginIds(), true), 403);

        $docName = null;
        
        $groupId = WhatsAppGroups::forOrigin($empOrigin);

        $currentTime = Carbon::now();
        $shiftId = Shift::currentProductionAt($currentTime)?->id;

        if (!$request->status) {
            return redirect()
                ->back()
                ->with('error', 'Belum memilih status HENKATEN atau STOP!');
        }

        $request->merge([
            'category' => Arr::wrap($request->input('category')),
            'henkatenManagement' => Arr::wrap($request->input('henkatenManagement')),
        ]);
        $request->validate([
            'line' => ['required', Rule::exists('lines', 'id')->where('origin_id', $empOrigin)->where('is_active', true)],
            'type' => ['required', Rule::in(['man', 'machine', 'method', 'material'])],
            'machine_id' => ['nullable', 'uuid', 'prohibited_unless:type,machine', Rule::exists('machines', 'id')
                ->where('origin_id', $empOrigin)->where('line_id', $request->line)->where('is_active', true)],
            'category' => ['required', 'array', 'min:1', 'max:5'],
            'category.*' => ['required', 'string', 'distinct', Rule::in(Henkaten::CATEGORIES)],
            'henkatenManagement' => ['required', 'array', 'min:1'],
            'henkatenManagement.*' => ['required', 'string', 'distinct', Rule::exists('henkaten_managements', 'id')
                ->where('origin_id', $empOrigin)->whereNull('deleted_at')],
        ]);
        $categories = array_values($request->category);
        $tableIds = array_values($request->henkatenManagement);

        if (!$shiftId) {
            return redirect()
                ->back()
                ->with('error', 'Shift produksi aktif tidak ditemukan!');
        }

        try {
            DB::beginTransaction();

            $lockedLine = Line::whereKey($request->line)->lockForUpdate()->firstOrFail();
            if (!$lockedLine->is_active) {
                throw new \DomainException('Line nonaktif tidak bisa menerima kasus Henkaten baru.');
            }
            $machine = $request->filled('machine_id') ? Machine::whereKey($request->machine_id)
                ->where('origin_id', $empOrigin)->where('line_id', $request->line)->where('is_active', true)->lockForUpdate()->first() : null;
            if ($request->filled('machine_id') && ! $machine) {
                throw new \RuntimeException('Mesin sudah berpindah atau nonaktif. Pilih ulang atau kosongkan pilihan mesin.');
            }
            $selectedTables = HenkatenManagement::where('origin_id', $empOrigin)->whereIn('id', $tableIds)
                ->lockForUpdate()->get()->keyBy('id');
            if ($selectedTables->count() !== count($tableIds)) {
                throw new \RuntimeException('Item Henkaten sudah diarsipkan. Pilih ulang item yang masih aktif.');
            }

            // storing image
            if ($request->has('photo')) {
                $doc = $request->file('photo');
                $docName = time() . '-' . $doc->getClientOriginalName();
                $doc->move(public_path('uploads/ts_henkaten'), $docName);
            }

            $henkaten = Henkaten::create([
                'type' => $type,
                '4M' => $request->type,
                'status' => $request->status,
                'shift_id' => $shiftId,
                'line_id' => $request->line,
                // The legacy ENUM does not include Quality Issue; categories is the complete selection.
                'category' => $categories[0] === 'Quality Issue' ? null : $categories[0],
                'categories' => $categories,
                'henkaten_management_id' => $tableIds[0],
                // Keep the selected table labels with the event, including after master edits.
                'henkaten_tables' => collect($tableIds)->map(fn ($id) => $selectedTables->get($id)->only(['id', 'table_no', 'henkaten_item']))->all(),
                'abnormality' => $request->abnormality,
                'photo' => $docName,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'date' => Carbon::now(),
                'is_done' => '0',
            ]);

            $henkaten->setRelation('line', $lockedLine);
            HenkatenNumber::assign($henkaten, $machine);

            $this->lineStatuses->sync($lockedLine, $request->type);
            $lockedLine->save();

            // create approval
            Approval::create([
                'henkaten_id' => $henkaten->id,
            ]);

            if ($groupId) {
                $henkaten->load(['line.origin', 'shift']);
                WhatsAppDelivery::enqueue($henkaten, 'incident',
                    WhatsAppMessage::incident($henkaten, auth()->user()->name),
                    $groupId
                );
            } else {
                Log::info('Alert Henkaten tidak masuk antrean WA karena tujuan grup tidak aktif atau belum diatur.', [
                    'origin_id' => $empOrigin,
                    'henkaten_id' => $henkaten->id,
                ]);
            }

            // push to websocket
            $this->pushData(true);
            // $this->mqttConnect('update' , '1');

            DB::commit();
            return redirect()
                ->back()
                ->with('success', 'Data berhasil disimpan!')
                ->with('draft_cleared', $request->input('_draft_key'));
        } catch (\Throwable $th) {
            DB::rollBack();
            return redirect()
                ->back()
                ->with('error', $th->getMessage());
        }

        return redirect()
            ->back()
            ->with('success', 'Data berhasil disimpan');
    }

    public function destroy(Request $request)
    {
        try {
            DB::beginTransaction();

            $henkatenInfo = Henkaten::findOrFail($request->id);
            $line = Line::whereKey($henkatenInfo->line_id)->lockForUpdate()->firstOrFail();
            $henkaten = Henkaten::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $type = $henkaten->{'4M'};

            $henkaten->reference()->delete();
            $henkaten->delete();

            $this->lineStatuses->sync($line, $type);
            $line->save();
            $this->pushData(true);
            
            DB::commit();

            return redirect()->back()->with('success', 'Henkaten deleted successfully!');
        } catch (\Throwable $th) {
            DB::rollBack();
            return redirect()->back()->with('error', $th->getMessage());
        }
    }

    public function troubleshootHenkaten(Request $request)
    {
        /**
         * =========================
         * 1) Tentukan Origin
         * =========================
         */
        $userOrigin = auth()->user()->origin_id;

        // origin_id user bisa json array atau string biasa
        $decoded = null;
        if ($userOrigin) {
            $decoded = json_decode($userOrigin, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $decoded = null;
            }
        }

        if (is_array($decoded)) {
            // kalau user punya banyak origin, ambil dari form hidden origin
            $empOrigin = (count($decoded) === 1) ? $decoded[0] : $request->input('origin');
        } else {
            // origin single
            $empOrigin = $request->input('origin') ?: $userOrigin;
        }

        /**
         * =========================
         * 2) Ambil data Henkaten
         * =========================
         */
        $henkatenInfo = Henkaten::with(['shift', 'line', 'henkatenManagement'])
            ->where('id', $request->input('henkaten_id'))
            ->whereHas('line', fn ($query) => $query->where('origin_id', $empOrigin))
            ->first();

        if (!$henkatenInfo) {
            return redirect()->back()->with('error', 'Data henkaten tidak ditemukan.');
        }

        // Identitas kejadian berasal dari database, bukan hidden input yang bisa diubah user.
        $request->merge([
            'henkaten_id' => $henkatenInfo->id,
            '4M' => $henkatenInfo->{'4M'},
            'status' => $henkatenInfo->status,
            'line' => $henkatenInfo->line_id,
        ]);

        /**
         * =========================
         * 3) Mapping Group WA
         * =========================
         */
        $groupId = WhatsAppGroups::forOrigin($empOrigin);

        /**
         * =========================
         * 4) First PIC
         * =========================
         */
        $firstPic = Pivot::briefingPerson(
            $empOrigin,
            'firstPic',
            Carbon::parse($henkatenInfo->date)->format('Y-m-d')
        )?->name ?? 'unknown';

        /**
         * =========================
         * 5) VALIDATION (SERVER SIDE)
         * =========================
         * Catatan penting:
         * - doneBy di Blade adalah input text, jadi validasi harus required|string (bukan compare '0')
         * - inspection/picQuality/picSafety juga sebaiknya required
         */
        $rules = [
            'henkaten_id'      => 'required',
            '4M'               => 'required|string|in:man,machine,method,material',
            'status'           => 'required|string|in:henkaten,stop,running,off',
            'line'             => 'required',
            'part'             => 'required|string|max:255',
            'beforeTreatment'  => 'required|string|in:ok,ng',
            'afterTreatment'   => 'required|string|in:ok,ng',
            'resultCheck'      => 'required|string|in:ok,ng',
            'inspection'       => 'required|string|in:need,no need',
            'picQuality'       => 'required|string|max:255',
            'picSafety'        => 'required|string|max:255',
            'doneBy'           => 'required|string|max:255',
            // troubleshoot textarea paduka display:none tapi tetap required di HTML, jadi wajib divalidasi juga:
            'troubleshoot'     => 'required|string',
            'photo'            => 'nullable|file|max:5120', // 5MB
        ];

        // tambahan khusus 4M=man
        if ($request->input('4M') === 'man') {
            $rules['before']   = 'nullable|array';
            $rules['after']    = 'nullable|array';
            $rules['before.*'] = 'nullable';
            $rules['after.*']  = 'nullable';
            $rules['picBefore']= 'nullable';
            $rules['picAfter'] = 'nullable';
        }

        $messages = [
            'part.required'            => 'Belum mengisi kolom Part!',
            // OK/NG kini radio segmented, bukan select ber-option "0": yang tidak
            // dipilih TIDAK terkirim sama sekali, jadi yang kena .required —
            // tanpa baris ini pesannya jatuh ke bahasa Inggris bawaan Laravel
            'beforeTreatment.required' => 'Belum memilih status Before Treatment!',
            'afterTreatment.required'  => 'Belum memilih status After Treatment!',
            'resultCheck.required'     => 'Belum memilih status Result Check!',
            'beforeTreatment.in'       => 'Belum memilih status Before Treatment!',
            'afterTreatment.in'        => 'Belum memilih status After Treatment!',
            'resultCheck.in'           => 'Belum memilih status Result Check!',
            'inspection.required'      => 'Belum memilih Inspection Report!',
            'picQuality.required'      => 'Belum mengisi PIC Quality!',
            'picSafety.required'       => 'Belum mengisi PIC Safety!',
            'doneBy.required'          => 'Belum mengisi Done By!',
            'troubleshoot.required'    => 'Kolom Troubleshoot wajib diisi!',
            'photo.max'                => 'Ukuran file maksimal 5MB.',
        ];

        $validated = \Validator::make($request->all(), $rules, $messages)->validate();

        /**
         * =========================
         * 6) Safety check untuk MAN: anti duplikat replacement
         * =========================
         */
        $employeeBefore = (array) $request->input('before', []);
        $employeeAfter  = (array) $request->input('after', []);
        $normalizeEmployeeId = function ($value) {
            $value = is_string($value) ? trim($value) : $value;

            return ($value === null || $value === '' || $value === '0' || $value === 0) ? null : $value;
        };

        if ($request->input('4M') === 'man') {
            $filteredAfter = array_values(array_filter($employeeAfter, function ($v) use ($normalizeEmployeeId) {
                return $normalizeEmployeeId($v) !== null;
            }));

            if (!empty($filteredAfter)) {
                $counts = array_count_values($filteredAfter);
                foreach ($counts as $val => $count) {
                    if ($count > 1) {
                        return redirect()->back()->withInput()->with('error', 'Employee cant be same!');
                    }
                }
            }
        }

        /**
         * =========================
         * 7) Simpan (Transaction rapih)
         * =========================
         */
        try {
            $docName = null;

            // upload file dulu (di luar transaction juga boleh, tapi ini aman)
            if ($request->hasFile('photo')) {
                $doc = $request->file('photo');
                $docName = time() . '-' . $doc->getClientOriginalName();
                $doc->move(public_path('uploads/ts_henkaten'), $docName);
            }

            DB::beginTransaction();

            $existingRecord = Troubleshoot::where('henkaten_id', $request->input('henkaten_id'))->first();
            Approval::firstOrCreate(
                ['henkaten_id' => $henkatenInfo->id],
                ['status' => 'Leader']
            );

            // payload utama (dipakai untuk create/update)
            $baseData = [
                'henkaten_id'       => $request->input('henkaten_id'),
                'troubleshoot'      => $request->input('troubleshoot'),
                'result_check'      => $request->input('resultCheck'),
                'pic_safety'        => $request->input('picSafety'),
                'inspection_report' => $request->input('inspection'),
                'part'              => $request->input('part'),
                'before_treatment'  => $request->input('beforeTreatment'),
                'after_treatment'   => $request->input('afterTreatment'),
                'pic_quality'       => $request->input('picQuality'),
                'done_by'           => $request->input('doneBy'),
            ];

            // hanya set photo kalau ada upload baru (biar update ga meng-null photo lama)
            if ($docName !== null) {
                $baseData['photo'] = $docName;
            }

            /**
             * =========================
             * 7A) 4M != man -> 1 record saja (create/update)
             * =========================
             */
            if ($request->input('4M') !== 'man') {
                if (!$existingRecord) {
                    Troubleshoot::create($baseData);
                } else {
                    Troubleshoot::where('henkaten_id', $request->input('henkaten_id'))->update($baseData);
                }

                DB::commit();
            } else {
                /**
                 * =========================
                 * 7B) 4M == man
                 * Fix celah utama:
                 * - Kalau semua after[] = 0 dan picAfter=0, sebelumnya TIDAK ADA row tersimpan,
                 *   tapi tetap success. Sekarang: selalu minimal 1 record tersimpan.
                 */

                $picAfter  = $normalizeEmployeeId($request->input('picAfter'));
                $picBefore = $normalizeEmployeeId($request->input('picBefore'));

                // 1) Siapkan list pairing employee before/after yang valid
                $pairs = [];
                foreach ($employeeAfter as $idx => $afterId) {
                    $afterId = $normalizeEmployeeId($afterId);

                    if ($afterId !== null) {
                        $pairs[] = [
                            'employee_before_id' => $normalizeEmployeeId($employeeBefore[$idx] ?? null),
                            'employee_after_id'  => $afterId,
                        ];
                    }
                }

                // 2) Kalau ada PIC replacement, treat sebagai "pair" khusus
                $hasPicReplacement = $picAfter !== null;
                $picPair = null;
                if ($hasPicReplacement) {
                    $picPair = [
                        'pic_before_id' => $picBefore,
                        'pic_after_id'  => $picAfter,
                    ];
                }

                /**
                 * STRATEGY:
                 * - Sistem paduka sekarang menyimpan mapping replacement di tabel Troubleshoot yang sama.
                 * - Biar tidak success palsu, kita pastikan minimal 1 row tersimpan:
                 *   a) kalau ada $pairs => simpan semua pairs (create beberapa row kalau memang design-nya begitu)
                 *   b) kalau tidak ada pairs tapi ada picPair => simpan 1 row untuk picPair
                 *   c) kalau tidak ada keduanya => simpan 1 row base (tanpa mapping) -> ini menutup celah
                 */

                // kalau sudah ada existing, lebih aman: hapus dulu row mapping lama (supaya update tidak bikin data “nyangkut”)
                // OPTIONAL: kalau memang 1 henkaten_id boleh banyak row, ini penting agar update tidak ketuker.
                Troubleshoot::where('henkaten_id', $request->input('henkaten_id'))->delete();

                $createdAny = false;

                // a) simpan employee pairs
                if (!empty($pairs)) {
                    foreach ($pairs as $p) {
                        $payload = array_merge($baseData, $p);

                        if ($hasPicReplacement) {
                            $payload['pic_before_id'] = $picPair['pic_before_id'];
                            $payload['pic_after_id']  = $picPair['pic_after_id'];
                        }

                        Troubleshoot::create($payload);
                        $createdAny = true;
                    }
                }

                // b) simpan PIC pair saja jika tidak ada employee pairs
                if (!$createdAny && $hasPicReplacement) {
                    $payload = array_merge($baseData, [
                        'employee_before_id' => null,
                        'employee_after_id'  => null,
                        'pic_before_id'      => $picPair['pic_before_id'],
                        'pic_after_id'       => $picPair['pic_after_id'],
                    ]);

                    Troubleshoot::create($payload);
                    $createdAny = true;
                }

                // c) simpan base row kalau bener-bener ga ada mapping apapun
                if (!$createdAny) {
                    $payload = array_merge($baseData, [
                        'employee_before_id' => null,
                        'employee_after_id'  => null,
                        'pic_before_id'      => null,
                        'pic_after_id'       => null,
                    ]);

                    Troubleshoot::create($payload);
                }

                DB::commit();
            }

            /**
             * =========================
             * 8) Setelah simpan -> update status line / notif WA (logika lama paduka)
             * (di sini minimal troubleshoot SUDAH PASTI ada, jadi tidak ada success palsu)
             * =========================
             */

            DB::transaction(function () use ($henkatenInfo) {
                $line = Line::whereKey($henkatenInfo->line_id)->lockForUpdate()->firstOrFail();
                $this->lineStatuses->sync(
                    $line,
                    $henkatenInfo->{'4M'},
                    $line->getAttribute('status_' . $henkatenInfo->{'4M'})
                );
                $line->save();
            });
            $this->pushData(true);

            // kalau status henkaten ini STOP, update line status berdasarkan item lain yg belum solved
            if ($request->input('status') === 'stop') {
                $otherStats = Henkaten::doesntHave('troubleshoot')
                    ->select('status')
                    ->where('is_done', '0')
                    ->where('line_id', $request->input('line'))
                    ->where('4M', $request->input('4M'))
                    ->get();

                if ($otherStats->isEmpty()) {
                    return redirect()->back()->with('success', 'Data berhasil disimpan!')->with('draft_cleared', $request->input('_draft_key'));
                }

                if ($otherStats->contains('status', 'stop')) {
                    if ($groupId) {
                        $incident = $henkatenInfo->fresh(['line.origin', 'shift', 'troubleshoot']);
                        WhatsAppDelivery::enqueue($incident, 'progress',
                            WhatsAppMessage::progress($incident, $firstPic),
                            $groupId
                        );
                    }

                    return redirect()->back()->with('success', 'Data berhasil disimpan!')->with('draft_cleared', $request->input('_draft_key'));
                }
            }

            return redirect()->back()->with('success', 'Data berhasil disimpan!')->with('draft_cleared', $request->input('_draft_key'));
        } catch (\Throwable $th) {
            DB::rollBack();
            return redirect()->back()->withInput()->with('error', $th->getMessage());
        }
    }

    public function troubleShootApproval(Request $request)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['LDR', 'SPV', 'MGR'], true), 403);
        $henkatenInfo = Henkaten::findOrFail($request->henkaten_id);

        try {
            DB::beginTransaction();

            $lockedLine = Line::whereKey($henkatenInfo->line_id)->lockForUpdate()->firstOrFail();
            $lockedHenkaten = Henkaten::whereKey($request->henkaten_id)->lockForUpdate()->firstOrFail();

            if (!in_array($lockedLine->origin_id, $user->activeOriginIds(), true)) {
                DB::rollBack();

                return response()->noContent(403);
            }

            [$field, $stage] = match ($user->role) {
                'LDR' => ['ldr', 'Leader'],
                'SPV' => ['spv', 'Supervisor'],
                'MGR' => ['mgr', 'Manager'],
            };
            $approval = $lockedHenkaten->approval()->lockForUpdate()->first()
                ?? new Approval(['henkaten_id' => $lockedHenkaten->id]);
            $signed = fn ($value) => filled($value) && $value !== '0';
            if (($user->role !== 'LDR' && !$signed($approval->ldr))
                || ($user->role === 'MGR' && !$signed($approval->spv))) {
                DB::rollBack();

                return back()->with('error', 'Persetujuan tahap sebelumnya belum tercatat.');
            }
            if ($signed($approval->{$field})) {
                DB::rollBack();

                return back()->with('error', 'Persetujuan tahap ini sudah tercatat.');
            }
            if (!$approval->fill([$field => $user->name, 'status' => $stage])->save()) {
                throw new \RuntimeException('Persetujuan gagal disimpan.');
            }

            if ($user->role === 'LDR') {
                $lockedHenkaten->is_done = '1';
                if (!$lockedHenkaten->save()) {
                    throw new \RuntimeException('Status kasus gagal disimpan.');
                }
                $fallback = $lockedHenkaten->status === 'stop'
                    ? 'henkaten'
                    : $lockedLine->getAttribute('status_' . $lockedHenkaten->{'4M'});

                $this->lineStatuses->sync($lockedLine, $lockedHenkaten->{'4M'}, $fallback);
                $lockedLine->save();

                $groupId = WhatsAppGroups::forOrigin($lockedLine->origin_id);
                if ($groupId) {
                    $lockedHenkaten->load(['line.origin', 'shift', 'troubleshoot']);
                    WhatsAppDelivery::enqueue($lockedHenkaten, 'approval',
                        WhatsAppMessage::progress($lockedHenkaten, $user->name),
                        $groupId
                    );
                }
            }


            DB::commit();

            // push to websocket
            $this->pushData(true);
            // $this->mqttConnect('update' , '1');

            return redirect()
                ->back()
                ->with('success', 'Berhasil diapprove!');
        } catch (\Throwable $th) {
            DB::rollback();
            report($th);
            return redirect()
                    ->back()
                    ->with('error', 'Gagal diapprove!');
        }
    }

    public function show(Henkaten $henkaten)
    {
        $henkaten->loadMissing('line');
        $originId = $henkaten->line?->origin_id;
        abort_unless($originId && in_array($originId, auth()->user()->activeOriginIds(), true), 403);

        return redirect()->route('history', ['originId' => $originId, 'incident' => $henkaten->id])
            ->withCookie(cookie('origin', $originId));
    }

    public function history($originId = null)
    {
        $empOrigin = auth()->user()->originAktif($originId);
        abort_unless($empOrigin, 403);

        $baseHistory = Henkaten::query()
            ->whereHas('line', fn($query) => $query->where('origin_id', $empOrigin));

        $incidentId = request()->validate(['incident' => 'nullable|string|max:191'])['incident'] ?? null;
        $linkedIncident = $incidentId ? (clone $baseHistory)
            ->with(['line', 'approval', 'henkatenManagement', 'troubleshoot.employee', 'reference'])->findOrFail($incidentId) : null;
        if ($linkedIncident?->isHandledMan()) {
            $linkedIncident->load('operatorReplacements');
        }

        $historyTotal = (clone $baseHistory)->count();
        $myActionTotal = (clone $baseHistory)->needsActionFor(auth()->user()->role)->count();
        $historyMonthTotal = (clone $baseHistory)
            ->whereBetween('date', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()])
            ->count();
        $historyUnfinishedTotal = (clone $baseHistory)->whereDoesntHave('troubleshoot')->count();
        $historyDistribution = (clone $baseHistory)
            ->select('4M', DB::raw('COUNT(*) as total'))
            ->groupBy('4M')
            ->pluck('total', '4M')
            ->mapWithKeys(fn($total, $type) => [strtolower((string) $type) => $total])
            ->sortDesc();
        $recentHistory = (clone $baseHistory)
            ->where('date', '>=', Carbon::today()->subDays(13))
            ->get(['date', 'status']);

        $historyQuery = (clone $baseHistory)
            ->with(['line', 'approval', 'henkatenManagement', 'troubleshoot.employee', 'reference']);
        if ($linkedIncident) {
            $historyQuery->whereKey($linkedIncident->id);
        }

        if ($search = trim((string) request('q'))) {
            $historyQuery->where(function ($query) use ($search) {
                $query->where('abnormality', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('categories', 'like', "%{$search}%")
                    ->orWhereHas('reference', fn ($reference) => $reference->where('case_number', 'like', "%{$search}%")
                        ->orWhere('machine_code', 'like', "%{$search}%")->orWhere('machine_name', 'like', "%{$search}%"))
                    ->orWhereHas('line', fn($line) => $line->where('name', 'like', "%{$search}%"));
            });
        }

        if ($lineId = request('line')) {
            $historyQuery->where('line_id', $lineId);
        }

        $type = strtolower((string) request('type'));
        if (in_array($type, ['man', 'method', 'material', 'machine'], true)) {
            $historyQuery->where('4M', $type);
        }

        $category = request('category');
        if (in_array($category, Henkaten::CATEGORIES, true)) {
            $historyQuery->where(fn ($query) => $query
                ->where('categories', 'like', '%'.json_encode($category).'%')
                ->orWhere(fn ($legacy) => $legacy->where('category', $category)
                    ->where(fn ($empty) => $empty->whereNull('categories')->orWhereJsonLength('categories', 0))));
        }

        $historyMonth = request('month');
        if (is_string($historyMonth) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $historyMonth)) {
            $start = Carbon::parse($historyMonth.'-01')->startOfDay();
            $historyQuery->where('date', '>=', $start)->where('date', '<', $start->copy()->addMonth());
        } else {
            $historyMonth = null;
        }

        $date = (string) request('date');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $historyQuery->whereDate('date', $date);
        }

        if (request('status') === 'mine') {
            $historyQuery->needsActionFor(auth()->user()->role);
            if (request('action') === 'troubleshoot') {
                $historyQuery->whereDoesntHave('troubleshoot');
            }
            if (request('action') === 'approval') {
                $historyQuery->whereHas('troubleshoot');
            }
        } elseif (request('status') === 'belum') {
            $historyQuery->whereDoesntHave('troubleshoot');
        } elseif (request('status') === 'approval') {
            $historyQuery
                ->whereHas('troubleshoot')
                ->where(function ($query) {
                    $query->whereDoesntHave('approval')
                        ->orWhereHas('approval', fn($approval) => $approval->whereNull('ldr'));
                });
        }

        $historySort = in_array(request('sort'), ['date', 'status'], true) ? request('sort') : 'date';
        $historyDirection = in_array(request('direction'), ['asc', 'desc'], true) ? request('direction') : 'desc';
        $historyPerPage = request('per_page', '10');
        $historyPerPage = is_string($historyPerPage)
            && ($historyPerPage === 'all' || in_array($historyPerPage, ['10', '25', '50', '100'], true))
                ? $historyPerPage
                : '10';
        $showAllHistory = $historyPerPage === 'all';

        if ($historySort === 'status') {
            $historyQuery->orderByRaw(
                "CASE
                    WHEN NOT EXISTS (SELECT 1 FROM troubleshoots WHERE troubleshoots.henkaten_id = henkatens.id) THEN 0
                    WHEN EXISTS (SELECT 1 FROM approvals WHERE approvals.henkaten_id = henkatens.id AND approvals.ldr IS NOT NULL AND approvals.ldr <> '' AND approvals.ldr <> '0') THEN 2
                    ELSE 1
                END {$historyDirection}"
            )->orderByDesc('henkatens.date');
        } else {
            $historyQuery->orderBy('henkatens.date', $historyDirection);
        }
        $historyQuery->orderBy('henkatens.id');

        $perPage = in_array($historyPerPage, ['10', '25', '50', '100'], true)
            ? (int) $historyPerPage
            : 10;
        if ($showAllHistory) {
            $perPage = max(1, (clone $historyQuery)->count());
        }

        $henkatenHistory = $historyQuery
            ->paginate($perPage)
            ->withQueryString();
                        
        return view('pages.website.history', [
            'henkatenHistory' => $henkatenHistory,
            'linkedIncident' => $linkedIncident,
            'historyTotal' => $historyTotal,
            'myActionTotal' => $myActionTotal,
            'historyMonthTotal' => $historyMonthTotal,
            'historyUnfinishedTotal' => $historyUnfinishedTotal,
            'historyDistribution' => $historyDistribution,
            'recentHistory' => $recentHistory,
            'originId' => $empOrigin,
            'historySort' => $historySort,
            'historyDirection' => $historyDirection,
            'historyMonth' => $historyMonth,
            'historyCategory' => in_array($category, Henkaten::CATEGORIES, true) ? $category : null,
            'historyPerPage' => $historyPerPage,
            'showAllHistory' => $showAllHistory,
            'lines' => Line::where('origin_id', $empOrigin)->orderBy('name')->get(),
        ]);
    }

    public function henkatenManagementIndex($originId = null)
    {
        if(json_decode(auth()->user()->origin_id)){
            if(count(json_decode(auth()->user()->origin_id)) == 1){
                $empOrigin = json_decode(auth()->user()->origin_id)[0]; // Get the first origin ID from the JSON field
                $origins = Origin::where('id', $empOrigin)->first();
            }else{
                $empOrigin = $originId ? $originId : auth()->user()->origin_id;
                $origins = Origin::where('id', $empOrigin)->first();
            }
        }else{
            $empOrigin = $originId ? $originId : auth()->user()->origin_id;
            $origins = Origin::where('id', $empOrigin)->first();
        }
        
        $henkatenManagement = HenkatenManagement::where('origin_id', $origins->id)->get();
        
        return view('pages.website.henkatenManagement', [
            'henkatenManagements' => $henkatenManagement,
            'origin' => $origins->id,
        ]);
    }

    public function henkatenManagementStore(Request $request)
    {
        $henkatenManagement = $request->input('repeater-group');
        $origin = $request->input('origin_id');

        // Initialize an array to store counts for each combination of fields
        $fieldCombinationCounts = [];

        // Loop through each entry and count occurrences of each combination of fields
        foreach ($henkatenManagement as $entry) {
            $fieldCombination = [strtoupper($entry['henkaten_item']), strtoupper($entry['table_no']), strtoupper($entry['4M'])];

            $fieldCombinationString = implode('|', $fieldCombination);

            if (!isset($fieldCombinationCounts[$fieldCombinationString])) {
                $fieldCombinationCounts[$fieldCombinationString] = 1;
            } else {
                $fieldCombinationCounts[$fieldCombinationString]++;
            }
        }

        // Check for duplicates
        $duplicates = [];
        foreach ($fieldCombinationCounts as $fieldCombinationString => $count) {
            if ($count > 1) {
                $fields = explode('|', $fieldCombinationString);
                $duplicates[] = [
                    'henkaten_item' => $fields[0],
                    'table_no' => $fields[1],
                    '4M' => $fields[2],
                ];
            }
        }

        // Check if there are duplicates
        if (!empty($duplicates)) {
            // Handle the case where duplicates are found
            return redirect()
                ->back()
                ->with('error', 'Data tidak boleh sama!');
        }

        foreach ($henkatenManagement as $name) {
            // error handling when item already exists in database (per origin)
            $existingTheme = HenkatenManagement::where('origin_id', $origin)
                ->where('table_no', $name['table_no'])
                ->where('4M', $name['4M'])
                ->where('henkaten_item', $name['henkaten_item'])
                ->first();
            if ($existingTheme) {
                return redirect()
                    ->back()
                    ->with('error', 'Henkaten management already exist!');
            }
        }

        try {
            DB::beginTransaction();

            foreach ($henkatenManagement as $entry) {
                HenkatenManagement::create([
                    'origin_id' => $origin,
                    'table_no' => $entry['table_no'],
                    'henkaten_item' => $entry['henkaten_item'],
                    '4M' => $entry['4M'],
                ]);
            }

            DB::commit();

            return redirect()
                ->back()
                ->with('success', 'Henkaten Management created successfully');
        } catch (\Throwable $th) {
            return redirect()
                ->back()
                ->with('error', 'Henkaten Management creation failed!');
        }
    }

    public function henkatenManagementRemove(Request $request)
    {
        $origin = $request->validate(['origin_id' => 'required|string'])['origin_id'];
        abort_unless(in_array($origin, $request->user()->activeOriginIds(), true), 403);

        HenkatenManagement::where('origin_id', $origin)->delete();

        return redirect()->back()->with('success', 'Item Master Henkaten diarsipkan. Riwayat kasus tetap tersimpan.');
    }

    public function autoUpdate(WeeklyPlanningRotation $rotation)
    {
        try {
            $rotation->rotate();
            $rotation->rotate(true);

            return ['success'];
        } catch (\Throwable $th) {
            return [
                'error' => $th->getMessage(),
            ];
        }
    }

    public function henkatenImport(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,csv|max:2048',
        ]);

        $origin = $request->origin;

        try {
            Excel::import(new HenkatenManagementImport($origin), $request->file('file'));
        } catch (\Throwable $th) {
            return redirect()->back()->with('error', 'Import failed: ' . $th->getMessage());
        }

        return redirect()->back()->with('success', 'Henkaten data imported successfully!');
    }

    public function export(Request $request)
    {
        $filters = $request->validate([
            'origin_id' => 'nullable|string',
            'start_date' => 'nullable|required_with:end_date|date_format:Y-m-d',
            'end_date' => 'nullable|required_with:start_date|date_format:Y-m-d|after_or_equal:start_date',
        ], [
            'start_date.required_with' => 'Pilih tanggal mulai ekspor.',
            'start_date.date_format' => 'Tanggal mulai ekspor tidak valid.',
            'end_date.required_with' => 'Pilih tanggal akhir ekspor.',
            'end_date.date_format' => 'Tanggal akhir ekspor tidak valid.',
            'end_date.after_or_equal' => 'Tanggal akhir ekspor tidak boleh sebelum tanggal mulai.',
        ]);
        $originId = $request->user()->originAktif($filters['origin_id'] ?? null);
        abort_unless($originId, 403);

        return Excel::download(new HenkatenExport(
            $originId, $filters['start_date'] ?? null, $filters['end_date'] ?? null
        ), 'henkaten.xlsx');
    }

    public function editHankatenManagement($origin, $table , $type, $item, $newTable, $newType, $newItem)
    {
        $newTable = $newTable ?? $table;
        $newType = $newType ?? $type;
        $newItem = $newItem?? $item;

        try {
            DB::beginTransaction();

            HenkatenManagement::where('origin_id', $origin)
                                ->where('table_no', $table)
                                ->where('4M', $type)
                                ->where('henkaten_item', $item)
                                ->update([
                                    'table_no' => $newTable,
                                    '4M' => $newType,
                                    'henkaten_item' => $newItem,
                                ]);

            DB::commit();
            return response()->json([
                'status' => 'success',
                'table' => $newTable,
                'type' => $newType,
                'item' => $newItem,
                'message' => 'Data berhasil diupdate!'
            ], 200);
        } catch (\Throwable $th) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => $th->getMessage(),
            ], 500);
        }
        
    }
}
