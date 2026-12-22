<?php

namespace App\Services;

use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Machine;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class MachineMap
{
    public static function targetKey(Line $line, array $layout, array $object): string
    {
        return hash('sha256', json_encode([$line->id, $line->photo, $layout['sha256'], $object['id'], $object['sourceBounds']]));
    }

    public static function layouts(Collection $lines): array
    {
        $photos = [];
        return $lines->mapWithKeys(function (Line $line) use (&$photos) {
            if (! array_key_exists($line->photo, $photos)) $photos[$line->photo] = LineMapLayout::forPhoto($line->photo);
            $layout = $photos[$line->photo];
            if (! $layout) return [$line->id => null];

            return [$line->id => [
                'photo' => $line->photo, 'url' => asset('assets/images/'.$line->photo), 'sha256' => $layout['sha256'],
                'objects' => collect($layout['objects'])->sortBy('id')->map(fn ($object) => [
                    'id' => $object['id'], 'key' => self::targetKey($line, $layout, $object),
                    'label' => 'Objek '.($object['id'] + 1).' · '.(($object['nama'] ?? '') ?: ($object['jenis'] ?? 'Peralatan')),
                    'bounds' => $object['sourceBounds'],
                ])->values()->all(),
            ]];
        })->all();
    }

    public static function bind(Machine $machine, Line $line, ?int $objectId, ?string $key): void
    {
        if ($objectId === null) {
            $machine->mapPosition()->delete();
            return;
        }
        $layout = LineMapLayout::forPhoto($line->photo);
        $object = collect($layout['objects'] ?? [])->firstWhere('id', $objectId);
        if (! $object || ! hash_equals(self::targetKey($line, $layout, $object), $key ?? '')) {
            throw ValidationException::withMessages(['map_object_id' => 'Denah atau objek sudah berubah. Pilih ulang objek pada map.']);
        }
        $target = self::targetKey($line, $layout, $object);
        if (\App\Models\MachineMapPosition::where('target_key', $target)->where('machine_id', '<>', $machine->id)->exists()) {
            throw ValidationException::withMessages(['map_object_id' => 'Objek ini sudah dikaitkan ke mesin lain pada line yang sama.']);
        }
        $machine->mapPosition()->updateOrCreate(['machine_id' => $machine->id], [
            'line_id' => $line->id, 'photo' => $line->photo, 'image_sha256' => $layout['sha256'],
            'object_id' => $objectId, 'target_key' => $target,
        ]);
    }

    public static function markers(Line $line, ?array $layout, Collection $machines, Collection $incidents): array
    {
        if (! $layout) return [];
        $objects = collect($layout['objects'])->keyBy('id');
        $milikLine = fn ($h) => $h->line_id === $line->id && $h->{'4M'} === 'machine';
        $belum = fn ($h) => ! $h->approval_lengkap || ! ($h->sudah_ditangani ?? $h->troubleshoot);
        $perMesin = fn ($h) => $h->reference?->machine_id;
        $open = $incidents->filter(fn ($h) => $milikLine($h) && $belum($h))->groupBy($perMesin);
        /*
         * Kasus yang sudah ditangani TIDAK langsung memadamkan mesinnya: tandanya
         * bertahan sampai shift berganti, sama seperti status 4M line, supaya shift
         * berjalan tetap tahu mesin mana yang tadi bermasalah.
         *
         * Yang membatasi umurnya is_done: Leader menyetujui -> is_done '1' dan
         * updated_at ikut bergerak, lalu visibleDuringShift() pada kueri yang
         * menjatuhkannya begitu shift berikutnya mulai. Baris lama yang terlanjur
         * is_done '0' sengaja tidak ikut -- tidak ada yang menjatuhkannya nanti.
         */
        $beres = $incidents->filter(fn ($h) => $milikLine($h) && ! $belum($h) && $h->is_done === '1')->groupBy($perMesin);

        return $machines->filter(fn ($m) => $m->line_id === $line->id)->map(function ($machine) use ($line, $layout, $objects, $open, $beres) {
            $position = $machine->mapPosition;
            $object = $position ? $objects->get($position->object_id) : null;
            if (! $object || ! hash_equals(self::targetKey($line, $layout, $object), $position->target_key)) return null;
            $issues = $open->get($machine->id, collect())->sortByDesc('date');
            $selesai = $beres->get($machine->id, collect())->sortByDesc('date');
            $status = $issues->isNotEmpty()
                ? ($issues->contains('status', 'stop') ? 'stop' : 'henkaten')
                : ($selesai->isNotEmpty() ? 'selesai' : ($machine->is_active ? 'running' : 'off'));
            // yang menentukan tanda di peta: kasus terbuka kalau ada, kalau tidak yang baru beres
            $riwayat = $issues->isNotEmpty() ? $issues : $selesai;
            $focus = $issues->firstWhere('status', $status) ?? $riwayat->first();
            $stage = $status === 'selesai'
                ? 'Sudah ditangani'
                : ($focus
                    ? (($focus->sudah_ditangani ?? $focus->troubleshoot) ? 'Menunggu approval' : 'Menunggu troubleshoot')
                    : ($machine->is_active ? 'Normal' : 'Nonaktif'));

            // Sejak kapan mesin ini abnormal: kasus PALING LAMA, bukan yang terbaru.
            // Kasus kedua di mesin yang sama tidak menyetel ulang jamnya.
            $sejak = $riwayat->last();

            return ['id' => $machine->id, 'object_id' => $position->object_id, 'code' => $machine->code, 'name' => $machine->name,
                'bounds' => $object['sourceBounds'], 'status' => $status, 'open_count' => $issues->count(), 'stage' => $stage,
                'done_count' => $selesai->count(),
                'since' => $sejak ? \Illuminate\Support\Carbon::parse($sejak->date)->toIso8601String() : null,
                'label' => $machine->code.' · '.$machine->name.' · '.$stage.($riwayat->isEmpty() ? '' : ' · '.$riwayat->count().' kasus'),
                'history_url' => route('machines.history', $machine),
                'url' => $focus ? route('henkaten.show', $focus) : route('machines.history', $machine),
            ];
        })->filter()->values()->all();
    }

    public static function state(Line $line): array
    {
        $machines = Machine::with('mapPosition')->where('line_id', $line->id)->where('origin_id', $line->origin_id)->get();
        // visibleDuringShift: jendela yang sama dengan halaman line. Kasus terbuka
        // selalu ikut; yang sudah selesai ikut hanya selama shift ini.
        $incidents = Henkaten::with('reference')->where('line_id', $line->id)->where('4M', 'machine')
            ->visibleOnLine(now())
            ->withExists(['troubleshoot as sudah_ditangani', 'approval as approval_lengkap' => fn ($a) => $a->lengkap()])->get();

        return self::markers($line, LineMapLayout::forPhoto($line->photo), $machines, $incidents);
    }
}
