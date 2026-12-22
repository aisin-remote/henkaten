<?php

namespace App\Http\Controllers;

use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Machine;
use App\Models\Origin;
use App\Services\DashboardNotifier;
use App\Services\LineMapSnapshot;
use App\Services\MachineMap;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MachineController extends Controller
{
    private function origin($originId = null): Origin
    {
        $user = auth()->user();
        $originId ??= $user->originAktif();
        abort_unless(in_array($originId, $user->activeOriginIds(), true), 403);

        return Origin::findOrFail($originId);
    }

    public function index(Request $request, $originId = null)
    {
        $origin = $this->origin($originId);
        $request->validate(['q' => 'nullable|string|max:200', 'page' => 'nullable|integer|min:1']);
        $base = Machine::where('origin_id', $origin->id);
        $lines = Line::where('origin_id', $origin->id)->orderBy('name')->get(['id', 'name', 'photo']);

        return view('pages.website.machines', [
            'origin' => $origin, 'originId' => $origin->id,
            'canManageMachines' => $request->user()->canManageMachines(),
            'machines' => (clone $base)->with(['line:id,name', 'mapPosition'])
                ->when($request->filled('q'), fn ($query) => $query->where(fn ($q) => $q
                    ->where('code', 'like', '%'.$request->string('q')->trim().'%')
                    ->orWhere('name', 'like', '%'.$request->string('q')->trim().'%')))
                ->orderBy('code')->paginate(20)->withQueryString(),
            'machineTotal' => (clone $base)->count(), 'machineActive' => (clone $base)->where('is_active', true)->count(),
            'lines' => $lines, 'machineMapLayouts' => MachineMap::layouts($lines),
        ]);
    }

    private function validated(Request $request, Origin $origin, ?Machine $machine = null): array
    {
        foreach (['code', 'name', 'position'] as $key) {
            if (is_string($request->input($key))) {
                $value = trim($request->input($key));
                $request->merge([$key => $key === 'code' ? mb_strtoupper($value) : $value]);
            }
        }
        $request->merge(['machine_record_id' => $machine?->id]);

        return $request->validate([
            'code' => ['required', 'string', 'max:100', Rule::unique('machines', 'code')->ignore($machine?->id)],
            'name' => ['required', 'string', 'max:255'],
            'line_id' => ['required', 'string', 'max:191', Rule::exists('lines', 'id')->where('origin_id', $origin->id)],
            'position' => ['nullable', 'string', 'max:100'],
            'is_active' => ['required', 'boolean'],
            'map_object_id' => ['nullable', 'integer', 'min:0'],
            'map_key' => ['nullable', 'string', 'size:64'],
        ], ['code.unique' => 'Kode mesin sudah digunakan.', 'line_id.exists' => 'Pilih line dari origin yang sama.']);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->canManageMachines(), 403);
        $origin = $this->origin($request->input('origin_id'));
        $data = $this->validated($request, $origin);
        DB::transaction(function () use ($data, $origin) {
            $line = Line::whereKey($data['line_id'])->where('origin_id', $origin->id)->lockForUpdate()->firstOrFail();
            $machine = Machine::create(Arr::except($data, ['map_object_id', 'map_key']) + ['origin_id' => $origin->id]);
            MachineMap::bind($machine, $line, isset($data['map_object_id']) ? (int) $data['map_object_id'] : null, $data['map_key'] ?? null);
            app(DashboardNotifier::class)->afterCommit();
        });

        return redirect()->route('machines.index', $origin->id)->with('success', 'Mesin berhasil ditambahkan.');
    }

    public function update(Request $request, Machine $machine)
    {
        abort_unless($request->user()->canManageMachines(), 403);
        $origin = $this->origin($machine->origin_id);
        $data = $this->validated($request, $origin, $machine);
        DB::transaction(function () use ($machine, $origin, $data) {
            // Keep the same line-then-machine lock order as Henkaten input.
            $line = Line::whereKey($data['line_id'])->where('origin_id', $origin->id)->lockForUpdate()->firstOrFail();
            $machine = Machine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
            $previousLine = $machine->line_id;
            $machine->update(Arr::except($data, ['map_object_id', 'map_key']));
            if ($previousLine !== $line->id || array_key_exists('map_object_id', $data) || array_key_exists('map_key', $data)) {
                MachineMap::bind($machine, $line, isset($data['map_object_id']) ? (int) $data['map_object_id'] : null, $data['map_key'] ?? null);
            }
            app(DashboardNotifier::class)->afterCommit();
        });

        return redirect()->route('machines.index', $origin->id)->with('success', 'Data mesin berhasil diperbarui.');
    }

    public function history(Machine $machine)
    {
        $origin = $this->origin($machine->origin_id);
        $machine->load('line:id,name');
        $records = Henkaten::with(['reference', 'line:id,name', 'troubleshoot'])
            ->whereHas('line', fn ($q) => $q->where('origin_id', $origin->id))
            ->whereHas('reference', fn ($q) => $q->where('machine_id', $machine->id))
            ->withExists(['approval as approval_lengkap' => fn ($q) => $q->lengkap()])
            ->orderByDesc('date')->orderBy('id')->paginate(20);

        return view('pages.website.machineHistory', ['machine' => $machine, 'origin' => $origin,
            'originId' => $origin->id, 'records' => $records]);
    }

    public function liveMap(Request $request, Line $line, LineMapSnapshot $snapshot)
    {
        $origin = $this->origin($line->origin_id);
        $request->validate([
            'arah' => 'required|integer|between:0,3',
            'scene' => 'nullable|string|size:64',
            'rotate' => 'sometimes|boolean',
        ]);
        $data = $snapshot->load($line, now());
        $scene = LineMapSnapshot::scene($line, (int) $request->arah, $data['activeEmployees'], $data['attendance'],
            $data['manHenkaten'], $data['manBorrowed'], $data['showUnscannedEmployeesOnMap'], $data['checkedOut']);
        $summary = LineMapSnapshot::status($line);
        $machines = MachineMap::markers($line, $scene['petaLayout'], $data['mapMachines'], $data['histories']->map->henkaten);
        $view = $data + $scene + $summary + compact('origin');
        $result = [
            'machines' => $machines, 'statuses' => $summary['statuses'], 'scene' => $scene['sceneKey'],
            'overall' => $summary['overall_status'], 'overallClass' => $summary['overallClass'],
            'shape' => $summary['shape_status'], 'color' => $summary['color_status'], 'pending' => $data['pendingHistoryCount'],
            'count' => $data['activeEmployees']->count(),
            'statusRows' => view('pages.website.partials.line-map-status', $view)->render(),
            'people' => view('pages.website.partials.line-map-people', $view)->render(),
        ];
        // Never resend the large SVG on a status-only event.
        if ($request->boolean('rotate') || $request->scene !== $scene['sceneKey']) {
            abort_unless($scene['petaLayout'], 409, 'Denah berubah. Muat ulang halaman.');
            $result['iso'] = view('pages.website.partials.line-map-iso', $view)->render();
            $result['pins'] = view('pages.website.partials.line-map-operators', $view)->render();
            $result['image'] = $scene['petaGambar'];
        }

        return response()->json($result)->header('Cache-Control', 'no-store, private');
    }

    public function mapState(Line $line)
    {
        $this->origin($line->origin_id);

        return response()->json(['machines' => MachineMap::state($line)])->header('Cache-Control', 'no-store, private');
    }
}
