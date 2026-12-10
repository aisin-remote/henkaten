<?php

namespace App\Http\Controllers;

use App\Models\Line;
use App\Models\Skill;
use App\Models\Origin;
use App\Models\MinimumSkill;
use Illuminate\Http\Request;
use App\Models\EmployeeSkill;
use Illuminate\Support\Facades\DB;

class skillController extends Controller
{
    public function index($originId = null)
    {
        // Get the origin id from the authenticated user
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
        
        $masterSkills = Skill::select('name', DB::raw('GROUP_CONCAT(level) as levels'))
            ->where('origin_id', $empOrigin)
            ->groupBy('name')
            ->get();

        return view('pages.website.registSkill', [
            'masterSkill' => $masterSkills,
            'originId' => $empOrigin,
        ]);
    }

    public function minimumIndex($originId = null)
    {
        // Get the origin id from the authenticated user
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

        // First, get the IDs from the `lines` table
        $lineIds = Line::where('origin_id', $empOrigin)->pluck('id');
        
        return view('pages.website.minimumSkill', [
            'minimumSkills' => MinimumSkill::with('skill')->whereIn('line_id', $lineIds)->get(),
            'skills' => Skill::select('name')->where('origin_id', $empOrigin)->distinct()->orderBy('name')->get(),
            'lines' => Line::where('origin_id', $empOrigin)->get()
        ]);
    }

    public function regist(Request $request)
    {
        if(json_decode(auth()->user()->origin_id)){
            if(count(json_decode(auth()->user()->origin_id)) == 1){
                $empOrigin = json_decode(auth()->user()->origin_id)[0];
            }else{
                $empOrigin = $request->origin;
            }
        }else{
            $empOrigin = $request->origin ? $request->origin : auth()->user()->origin_id;
        }

        $skills = $request->input('repeater-group');

        // Extract the lowercase "name" values from each inner array
        $names = array_map('strtoupper', array_column($skills, 'name'));

        // Count occurrences of each name
        $nameCounts = array_count_values($names);
        
        // Check for duplicates
        $duplicates = [];
        foreach ($nameCounts as $name => $count) {
            if ($count > 1) {
                $duplicates[] = $name;
            }
        }

        // Check if there are duplicates
        if (!empty($duplicates)) {
            // Handle the case where duplicates are found
            return redirect()->back()->with('error', 'Skill cant be same!');
        }

        foreach($names as $name){
            // error handling when theme already exists in database
            $existingSkill = Skill::whereRaw('UPPER(name) = ?', $name)->where('origin_id', $empOrigin)->first();
            if($existingSkill){
                return redirect()->back()->with('error', 'Skill already exist!');
            }
        }

        try {
            DB::beginTransaction();

            foreach ($skills as $skill) {
                for ($i = 1; $i <= 4; $i++) {
                    Skill::create([
                        'origin_id' => $empOrigin,
                        'name' => $skill['name'],
                        // Numeric ENUM values must be strings; integers select the ENUM index.
                        'level' => (string) $i
                    ]);
                }
            }

            DB::commit();

            return redirect()->back()->with('success', 'Skill created successfully!');
        } catch (\Throwable $th) {
            return redirect()->back()->with('error', 'Skill creation failed!');
        }
    }

    public function editSkill(Request $request, $old, $new)
    {
        if($new == '' || $new == null){
            return response()->json([
                'status' => 'error',
                'message' => 'Skill tidak boleh kosong!',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $skills = Skill::where('name', $old);
            if ($request->filled('origin')) {
                $skills->where('origin_id', $request->query('origin'));
            }

            if (!$skills->exists()) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Skill tidak ditemukan.',
                ], 404);
            }

            $skills->update(['name' => $new]);

            DB::commit();
            
            return response()->json([
                'status' => 'success',
                'data' => $new,
                'message' => 'Skill berhasil diubah.'
            ],200);
        } catch (\Throwable $th) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => $th->getMessage(),
            ],500);
        }
    }

    public function minimumRegist(Request $request)
    {        
        $create = null;
        $validatedData = $request->validate([
            'skill' => 'required',
            'pos' => 'required',
            'line' => 'required',
            'level' => 'required',
        ]);

        try {
            DB::beginTransaction();

            for ($i = 0; $i < count($validatedData['skill']); $i++) {
                
                // check if any data empty
                if($request->line[$i] == 0){
                    return redirect()->back()->with('warning', 'Belum input skill');
                }
                
                if($request->pos[$i] == 0){
                    return redirect()->back()->with('warning', 'Belum input pos');
                }
                
                if($request->skill[$i] == 0){
                    return redirect()->back()->with('warning', 'Belum input skill');
                }
                
                if($request->level[$i] == 0){
                    return redirect()->back()->with('warning', 'Belum input level');
                }
                
                $skill = Skill::where('origin_id', Line::findOrFail($validatedData['line'][$i])->origin_id)
                    ->where('name', $validatedData['skill'][$i])
                    ->where('level', $validatedData['level'][$i])
                    ->firstOrFail();

                // Check if the MinimumSkill record already exists
                $existingMinimumSkill = MinimumSkill::join('skills', 'minimum_skills.skill_id', '=', 'skills.id')
                    ->where('minimum_skills.pos', $request->pos[$i])
                    ->where('minimum_skills.line_id', $request->line[$i])
                    ->where('skills.name', $validatedData['skill'][$i])
                    ->get();

                if ($existingMinimumSkill->isEmpty()) {
                    $create = MinimumSkill::create([
                        'skill_id' => $skill->id,
                        'pos' => $request->pos[$i],
                        'line_id' => $request->line[$i],
                    ]);
                }
            }
            // Commit the transaction
            DB::commit();

            if ($create !== null) {
                return redirect()->back()->with('success', 'Minimum skill berhasil ditambah!');
            } else if($create === null) {
                return redirect()->back()->with('error', 'Data yang di input sudah ada.');
            }
        } catch (\Throwable $th) {
            // Rollback the transaction in case of an exception
            DB::rollBack();
            return redirect()->back()->with('error', $th->getMessage());
        }
    }

    public function checkSkill(Request $request)
    {
        $line = $request->line;
        $pos = $request->pos;
        $skill = $request->skill;

        // check skill if skill is already registerd in minimum skill
        // get skill name in spesific line and pos
        $skills = MinimumSkill::with('skill')->where('line_id', $line)->where('pos', $pos)->get();
        if (!$skills) {
            return response()->json([
                'status' => 'success',
                'message' => 'skill bisa didaftarkan!'
            ], 200);
        }

        foreach ($skills as $item) {
            if ($item->skill->name == $skill) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'skill sudah terdaftar!'
                ]);
            } else {
                return response()->json([
                    'status' => 'success',
                    'message' => 'skill bisa didaftarkan!'
                ], 200);
            }
        }
    }

    public function minimumRegistEdit($id)
    {
        $minimumSkill = MinimumSkill::findOrFail($id);
        $lines = Line::with('position')->get();
        $skills = Skill::selectRaw('MAX(id) as id, name')->groupBy('name')->get();
        $skillName = Skill::all();
        $linePositions = $lines->mapWithKeys(function ($line) {
            $positions = $line->position
                ->sortBy(function ($position) {
                    return is_numeric($position->pos) ? (int) $position->pos : PHP_INT_MAX;
                })
                ->pluck('pos')
                ->values();

            return [$line->id => $positions];
        });
        $selectedPositions = $linePositions[$minimumSkill->line_id] ?? collect();

        return view('pages.website.editMinimumSkill', compact('minimumSkill', 'lines', 'skills', 'skillName', 'linePositions', 'selectedPositions'));
    }

    public function minimumRegistUpdate(Request $request, $id)
    {
        $minimumSkill = MinimumSkill::findOrFail($id);
        $line = Line::with('position')->findOrFail($request->line);
        $skill = Skill::where('origin_id', $line->origin_id)->where('name', $request->skill)
            ->where('level', $request->level)
            ->first();

        if (!$skill) {
            return redirect()->back()->with('error', 'Skill atau level belum terdaftar!');
        }

        $positionExists = $line->position->contains(function ($position) use ($request) {
            return (string) $position->pos === (string) $request->pos;
        });

        if (!$positionExists) {
            return redirect()->back()->with('error', 'Pos tidak sesuai dengan master line!');
        }

        // Check if the MinimumSkill record already exists
        $existingMinimumSkill = MinimumSkill::join('skills', 'minimum_skills.skill_id', '=', 'skills.id')
                    ->where('minimum_skills.id', '<>', $minimumSkill->id)
                    ->where('minimum_skills.pos', $request->pos)
                    ->where('minimum_skills.line_id', $request->line)
                    ->where('skills.name', $request->skill) 
                    ->exists();

        if($existingMinimumSkill){
            return redirect('skill/minimum')->with('error', 'Data yang di input sudah ada atau sama!');
        }

        try {
            DB::beginTransaction();

            // update skill
            MinimumSkill::where('id', $id)->update([
                'skill_id' => $skill->id,
                'pos' => $request->pos,
                'line_id' => $request->line,
            ]);

            DB::commit();

            return redirect('skill/minimum')->with('success', 'Minimum skill berhasil diubah!');
        } catch (\Throwable $th) {
            DB::rollBack();
            return redirect()->back()->with('error', $th->getMessage());
        }
    }

    public function destroy($id)
    {
        if (request()->isMethod('delete')) {
            $employee = MinimumSkill::findOrFail($id);
            $employee->delete();

            return redirect()->back()->with('success', 'Minimum Skill deleted successfully!');
        } else {
            // Handle unsupported methods
            return response()->json(['error' => 'Method not allowed'], 405);
        }
    }

    public function destroySkill(Request $request, $name)
    {
        $origin = $request->validate(['origin' => 'required|string'])['origin'];
        abort_unless(in_array($origin, $request->user()->activeOriginIds(), true), 403);

        return DB::transaction(function () use ($origin, $name) {
            $skills = Skill::where('origin_id', $origin)->where('name', $name)->lockForUpdate()->get(['id']);
            abort_if($skills->isEmpty(), 404);

            $ids = $skills->modelKeys();
            if (EmployeeSkill::whereIn('skill_id', $ids)->exists() || MinimumSkill::whereIn('skill_id', $ids)->exists()) {
                return redirect()->back()->with('error', 'Skill masih digunakan pada data karyawan atau minimum skill.');
            }

            Skill::whereKey($ids)->delete();

            return redirect()->back()->with('success', 'Skill berhasil dihapus.');
        });
    }
}
