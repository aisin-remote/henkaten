<?php

namespace App\Http\Controllers;

use App\Models\Yell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class YellController extends Controller
{
    public function index()
    {
        $yells = Yell::all();
        return view('pages.website.yel', ['yells' => $yells]);
    }

    public function regist(Request $request)
    {
        $data = $request->validate([
            'item_no_1' => 'required|string|max:255',
            'item_no_2' => 'required|string|max:255',
            'item_no_3' => 'required|string|max:255',
            'date' => 'required|date|unique:yells,date',
        ]);

        try {
            DB::beginTransaction();
            $data['name'] = substr($data['item_no_1'], 0, 100);
            Yell::create($data);

            DB::commit();

            return redirect()->back()->with('success', 'Yell-yell created successfully');
        } catch (\Throwable $th) {
            return redirect()->back()->with('error', 'Yell-yell creation failed!');
        }
    }

    public function editYell(Request $request)
    {
        try {
            $yell = Yell::findOrFail($request->route('id'));
            $data = $request->validate([
                'item_no_1' => 'required|string|max:255',
                'item_no_2' => 'required|string|max:255',
                'item_no_3' => 'required|string|max:255',
                'date' => 'required|date|unique:yells,date,' . $yell->id,
            ]);
            $data['name'] = substr($data['item_no_1'], 0, 100);
            $yell->update($data);

            return response()->json([
                'status' => 'success',
                'message' => 'Yel-yel berhasil diubah.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ]);
        }
    }

    public function destroy($id)
    {
        try {
            DB::beginTransaction();

            Yell::destroy($id);

            DB::commit();
            return redirect()->back()->with('success', 'Theme deleted successfully!');
        } catch (\Throwable $th) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error deleting theme!');
        }
    }
}
