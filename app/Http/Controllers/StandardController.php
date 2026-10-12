<?php

namespace App\Http\Controllers;

use App\Models\Origin;
use App\Models\Standard;
use Illuminate\Http\Request;

class StandardController extends Controller
{
    public function index($originId = null)
    {
        $empOrigin = auth()->user()->originAktif($originId);

        return view('pages.website.standard', [
            'standards' => Standard::milikOrigin($empOrigin)->get(),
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

            // satu folder per plant; lihat alasannya di OplController
            $fileName = $file->getClientOriginalName();
            $file->move(public_path('uploads/standard/' . $empOrigin), $fileName);

            Standard::create([
                'origin_id' => $empOrigin,
                'file' => $empOrigin . '/' . $fileName,
            ]);
        }

        return redirect()->back()->with('success', 'Form submitted successfully!');
    }
}
