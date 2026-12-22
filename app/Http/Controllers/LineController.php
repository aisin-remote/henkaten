<?php

namespace App\Http\Controllers;

use App\Models\EmployeeActive;
use App\Models\Line;
use App\Models\MinimumSkill;
use App\Models\Origin;
use App\Models\Position;
use App\Services\DashboardNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LineController extends Controller
{
    public function index(Request $request, $originId = null)
    {
        // Get the origin id from the authenticated user
        if (json_decode(auth()->user()->origin_id)) {
            if (count(json_decode(auth()->user()->origin_id)) == 1) {
                $empOrigin = json_decode(auth()->user()->origin_id)[0];
                $origins = Origin::where('id', $empOrigin)->first();
            } else {
                $empOrigin = $originId ? $originId : auth()->user()->origin_id;
                $origins = Origin::where('id', $empOrigin)->first();
            }
        } else {
            $empOrigin = $originId ? $originId : auth()->user()->origin_id;
            $origins = Origin::where('id', $empOrigin)->first();
        }

        $baseLines = Line::where('origin_id', $empOrigin);
        $totalLines = (clone $baseLines)->count();
        $totalPositions = Position::whereHas('line', fn ($query) => $query->where('origin_id', $empOrigin))->count();
        $withCoordinates = (clone $baseLines)->whereHas('position', fn ($query) => $query
            ->whereNotNull('top')
            ->whereNotNull('left'))
            ->count();

        $lines = (clone $baseLines)
            ->with(['origin:id,name', 'position'])
            ->withCount('position')
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->string('q')->trim().'%'))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $origins = Origin::active()->orderBy('name', 'asc')->get();

        return view('pages.website.addLine', compact(
            'lines',
            'origins',
            'totalLines',
            'totalPositions',
            'withCoordinates'
        ));
    }

    public function store(Request $request)
    {
        $positions = collect($request->positions ?? [])
            ->filter(function ($item) {
                return !empty($item['pos']) || !empty($item['size']) || !empty($item['top']) || !empty($item['left']);
            })
            ->values()
            ->all();

        $request->merge([
            'positions' => $positions
        ]);

        $validated = $request->validate([
            'origin_id' => 'required|exists:origins,id',
            'name' => 'required|string|max:255',
            'photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
            'positions' => 'required|array|min:1',
            'positions.*.pos' => 'required|string|max:255',
            'positions.*.size' => 'required|integer|min:1',
            'positions.*.top' => 'nullable|integer|min:0',
            'positions.*.left' => 'nullable|integer|min:0',
        ]);

        DB::beginTransaction();

        try {
            $photoPath = null;

            if ($request->hasFile('photo')) {
                $file = $request->file('photo');

                $fileName = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();

                $file->move(public_path('assets/images'), $fileName);

                $photoPath = $fileName;
            }

            $totalEmp = count($validated['positions']);

            $line = Line::create([
                'origin_id' => $validated['origin_id'],
                'name' => $validated['name'],
                'photo' => $photoPath,
                'total_emp' => $totalEmp,
                'status_man' => 'running',
                'status_method' => 'running',
                'status_machine' => 'running',
                'status_material' => 'running',
            ]);

            foreach ($validated['positions'] as $position) {
                $line->position()->create([
                    'pos' => $position['pos'],
                    'size' => $position['size'],
                    'top' => $position['top'] ?? null,
                    'left' => $position['left'] ?? null,
                ]);
            }

            DB::commit();

            return redirect()
                ->back()
                ->with('success', 'Master line berhasil ditambahkan.');
        } catch (\Throwable $th) {
            DB::rollBack();

            if (!empty($photoPath) && file_exists(public_path('assets/images/' . $photoPath))) {
                unlink(public_path('assets/images/' . $photoPath));
            }

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Gagal menambahkan master line. ' . $th->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'origin_id' => 'required|exists:origins,id',
            'name' => 'required|string|max:255',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'positions' => 'required|array|min:1',
            'positions.*.id' => 'present|nullable|uuid|distinct',
            'positions.*.pos' => 'required|string|max:255|distinct',
            'positions.*.size' => 'required|integer|min:1',
            'positions.*.top' => 'nullable|integer|min:0',
            'positions.*.left' => 'nullable|integer|min:0',
        ]);

        $originIds = $request->user()->activeOriginIds();
        abort_unless(in_array($validated['origin_id'], $originIds, true), 403);
        Line::whereIn('origin_id', $originIds)->findOrFail($id);

        $newPhoto = null;
        DB::beginTransaction();

        try {
            $line = Line::whereIn('origin_id', $originIds)->lockForUpdate()->findOrFail($id);
            $existing = $line->position()->lockForUpdate()->get()->keyBy('id');
            if ($line->origin_id !== $validated['origin_id'] && $this->lineDependency($line, $existing->modelKeys())) {
                throw new \RuntimeException('Origin tidak bisa diubah karena line sudah memiliki data terkait atau riwayat.');
            }
            $submittedIds = collect($validated['positions'])->pluck('id')->filter()->all();

            foreach ($validated['positions'] as $position) {
                if ($position['id'] && $existing->get($position['id'])?->pos !== $position['pos']) {
                    throw new \RuntimeException('Posisi berubah atau tidak cocok dengan line ini. Muat ulang halaman dan coba lagi.');
                }
            }

            $removed = $existing->except($submittedIds);
            $removedIds = $removed->modelKeys();
            if ($removedIds && (
                EmployeeActive::whereIn('pos_id', $removedIds)->exists()
                || MinimumSkill::where('line_id', $line->id)->whereIn('pos', $removed->pluck('pos'))->exists()
            )) {
                throw new \RuntimeException('Posisi masih dipakai planning, riwayat absensi, atau minimum skill.');
            }

            $photoPath = $line->photo;

            if ($request->hasFile('photo')) {
                $file = $request->file('photo');
                $newPhoto = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('assets/images'), $newPhoto);
            }

            $line->update([
                'origin_id' => $validated['origin_id'],
                'name' => $validated['name'],
                'photo' => $newPhoto ?? $photoPath,
                'total_emp' => count($validated['positions']),
            ]);

            $line->position()->whereKey($removedIds)->delete();

            foreach ($validated['positions'] as $position) {
                $attributes = [
                    'pos' => $position['pos'],
                    'size' => $position['size'],
                    'top' => $position['top'] ?? null,
                    'left' => $position['left'] ?? null,
                ];
                if (!empty($position['id'])) {
                    $existing->get($position['id'])->update($attributes);
                } else {
                    $line->position()->create($attributes);
                }
            }

            app(DashboardNotifier::class)->afterCommit();
            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            if ($newPhoto && is_file(public_path('assets/images/' . $newPhoto))) {
                unlink(public_path('assets/images/' . $newPhoto));
            }

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Gagal update master line. ' . $th->getMessage());
        }

        if ($newPhoto && $photoPath && !Line::where('photo', $photoPath)->exists()
            && is_file(public_path('assets/images/' . $photoPath))) {
            unlink(public_path('assets/images/' . $photoPath));
        }

        return redirect()->back()->with('success', 'Master line berhasil diupdate.');
    }

    public function updateMasterStatus(Request $request, $id, DashboardNotifier $notifier)
    {
        $request->validate(['is_active' => 'required|boolean']);
        $line = Line::whereIn('origin_id', $request->user()->activeOriginIds())->findOrFail($id);
        $active = $request->boolean('is_active');
        $line->update(['is_active' => $active]);
        $notifier->afterCommit();

        return back()->with('success', $active ? 'Line diaktifkan.' : 'Line dinonaktifkan. Riwayat tetap tersimpan.');
    }

    public function destroy(Request $request, $id, DashboardNotifier $notifier)
    {
        return DB::transaction(function () use ($request, $id, $notifier) {
            $line = Line::whereIn('origin_id', $request->user()->activeOriginIds())->lockForUpdate()->findOrFail($id);
            $positionIds = $line->position()->lockForUpdate()->pluck('id')->all();
            if ($dependency = $this->lineDependency($line, $positionIds)) {
                return back()->with('error', $dependency.' Nonaktifkan line untuk menyimpan riwayat.');
            }

            $line->position()->delete();
            $line->delete();
            $notifier->afterCommit();

            return back()->with('success', 'Master line berhasil dihapus.');
        }, 3);
    }

    private function lineDependency(Line $line, array $positionIds): ?string
    {
        foreach (['machines', 'henkatens', 'employee_active', 'pic_active', 'mh_active', 'minimum_skills',
            'henkaten_man', 'henkaten_machine', 'henkaten_method', 'henkaten_material'] as $table) {
            if (DB::table($table)->where('line_id', $line->id)->exists()) {
                return 'Line masih memiliki data terkait.';
            }
        }
        if (DB::table('line_status_events')->where('line_id', $line->id)->whereNotNull('from_status')->exists()) {
            return 'Line masih memiliki riwayat status.';
        }
        if (EmployeeActive::whereIn('pos_id', $positionIds)->exists()) {
            return 'Pos line masih dipakai planning.';
        }

        return null;
    }
}
