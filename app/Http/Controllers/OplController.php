<?php

namespace App\Http\Controllers;

use App\Models\Opl;
use App\Models\Origin;
use Illuminate\Http\Request;

class OplController extends Controller
{
    public function index($originId = null)
    {
        $empOrigin = auth()->user()->originAktif($originId);

        return view('pages.website.opl', [
            'opls' => Opl::milikOrigin($empOrigin)->get(),
            'origin' => Origin::find($empOrigin),
        ]);
    }

    public function handleFormSubmission(Request $request)
    {
        // Validate the form data
        $request->validate([
            'repeater-group.*.name' => 'required|file|mimes:pdf,xls,xlsx,csv,jpg,jpeg,png,gif|max:20480',
        ]);

        $empOrigin = auth()->user()->originAktif($request->origin);
        $repeaterData = $request->file('repeater-group');

        foreach ($repeaterData as $fileData) {
            $file = $fileData['name'];

            // Berkas masuk ke folder per plant: namanya dipakai apa adanya, jadi
            // dua plant yang mengunggah "OPL cek Crimping.pdf" akan saling
            // menimpa kalau ditaruh di satu folder.
            $fileName = $file->getClientOriginalName();
            $file->move(public_path('uploads/opl/' . $empOrigin), $fileName);

            Opl::create([
                'origin_id' => $empOrigin,
                'file' => $empOrigin . '/' . $fileName,
            ]);
        }

        return redirect()->back()->with('success', 'Form submitted successfully!');
    }
}
