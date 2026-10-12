<?php

namespace App\Http\Controllers;

use App\Models\Yell;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class YellController extends Controller
{
    public function index()
    {
        $yells = Yell::all()
            ->sortBy(fn (Yell $yell) => $yell->dayOfMonth())
            ->values();

        return view('pages.website.yel', ['yells' => $yells]);
    }

    public function regist(Request $request)
    {
        $data = $this->validatedSchedule($request);

        try {
            DB::beginTransaction();
            $data['name'] = substr($data['item_no_1'], 0, 100);
            Yell::create($data);

            DB::commit();

            return redirect()->back()->with('success', 'Yel-yel berhasil ditambahkan.');
        } catch (\Throwable $th) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Yel-yel gagal ditambahkan.');
        }
    }

    public function editYell(Request $request)
    {
        $yell = Yell::findOrFail($request->route('id'));
        $data = $this->validatedSchedule($request, $yell);

        try {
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

    private function validatedSchedule(Request $request, ?Yell $ignore = null): array
    {
        $data = $request->validate([
            'item_no_1' => 'required|string|max:255',
            'item_no_2' => 'required|string|max:255',
            'item_no_3' => 'required|string|max:255',
            'day' => 'required|integer|between:1,31',
        ]);

        $sameDay = Yell::query()->whereDay('date', (int) $data['day']);
        if ($ignore) {
            $sameDay->whereKeyNot($ignore->getKey());
        }

        if ($sameDay->exists()) {
            throw ValidationException::withMessages([
                'day' => 'Yel-yel untuk tanggal ini sudah tersedia.',
            ]);
        }

        // Januari dipakai sebagai nilai penyimpanan netral karena selalu punya 31 hari.
        // Bulan dan tahunnya tidak memiliki arti bisnis; dashboard hanya membaca harinya.
        $data['date'] = Carbon::create(2000, 1, (int) $data['day'])->toDateString();
        unset($data['day']);

        return $data;
    }

    public function destroy($id)
    {
        try {
            DB::beginTransaction();

            Yell::destroy($id);

            DB::commit();
            return redirect()->back()->with('success', 'Yel-yel berhasil dihapus.');
        } catch (\Throwable $th) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Yel-yel gagal dihapus.');
        }
    }
}
