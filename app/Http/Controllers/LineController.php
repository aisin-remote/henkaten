<?php

namespace App\Http\Controllers;

use App\Models\Line;
use App\Models\Origin;
use App\Models\Position;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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
        $line = Line::with('position')->findOrFail($id);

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
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'positions' => 'required|array|min:1',
            'positions.*.pos' => 'required|string|max:255',
            'positions.*.size' => 'required|integer|min:1',
            'positions.*.top' => 'nullable|integer|min:0',
            'positions.*.left' => 'nullable|integer|min:0',
        ]);

        DB::beginTransaction();

        try {
            $photoPath = $line->photo;

            if ($request->hasFile('photo')) {
                if ($line->photo && file_exists(public_path('assets/images/' . $line->photo))) {
                    unlink(public_path('assets/images/' . $line->photo));
                }

                $file = $request->file('photo');

                $fileName = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();

                $file->move(public_path('assets/images'), $fileName);

                $photoPath = $fileName;
            }

            $line->update([
                'origin_id' => $validated['origin_id'],
                'name' => $validated['name'],
                'photo' => $photoPath,
                'total_emp' => count($validated['positions']),
            ]);

            $line->position()->delete();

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
                ->with('success', 'Master line berhasil diupdate.');
        } catch (\Throwable $th) {
            DB::rollBack();

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Gagal update master line. ' . $th->getMessage());
        }
    }

    public function destroy($id)
    {
        $line = Line::with('position')->findOrFail($id);
        if (\App\Models\Machine::where('line_id', $line->id)->exists()) {
            return redirect()->back()->with('error', 'Line masih memiliki data mesin. Pindahkan mesin sebelum menghapus line ini.');
        }

        DB::beginTransaction();

        try {
            if ($line->photo && Storage::disk('public')->exists($line->photo)) {
                Storage::disk('public')->delete($line->photo);
            }

            $line->position()->delete();
            $line->delete();

            DB::commit();

            return redirect()
                ->back()
                ->with('success', 'Master line berhasil dihapus.');
        } catch (\Throwable $th) {
            DB::rollBack();

            return redirect()
                ->back()
                ->with('error', 'Gagal menghapus master line. ' . $th->getMessage());
        }
    }
}
