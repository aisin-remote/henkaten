<?php

namespace App\Http\Controllers;

use App\Support\TrialViewData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class TrialController extends Controller
{
    public function render(Request $request, TrialViewData $views)
    {
        abort_unless($request->user()->isTrial(), 403);
        abort_if(strlen($request->getContent()) > 2 * 1024 * 1024, 413);
        foreach (['state', 'query'] as $key) {
            if (is_string($request->input($key))) {
                $request->merge([$key => json_decode($request->input($key), true)]);
            }
        }
        $input = $request->validate([
            'page' => ['required', Rule::in(array_keys(TrialViewData::PAGES))],
            'id' => 'nullable|string|max:100',
            'state' => 'required|array',
            'state.role' => ['required', Rule::in(['JP', 'LDR', 'SPV', 'MGR', 'ADMIN'])],
            'state.originId' => 'present|nullable|string|max:100',
            'state.shiftId' => 'required|string|max:100',
            'state.origins' => 'present|array|max:500',
            'state.lines' => 'present|array|max:500',
            'state.machines' => 'sometimes|array|max:2000',
            'state.employees' => 'present|array|max:2000',
            'state.incidents' => 'present|array|max:2000',
            'state.planning' => 'present|array|max:2000',
            'state.shifts' => 'required|array|max:20',
            'state.attendance' => 'present|array|max:5000',
            'state.skills' => 'present|array|max:2000',
            'state.minimumSkills' => 'present|array|max:2000',
            'state.management' => 'present|array|max:2000',
            'state.yells' => 'present|array|max:100',
            'state.themes' => 'present|array|max:500',
            'state.documents' => 'present|array|max:500',
            'state.judgements' => 'present|array|max:500',
            'state.briefing' => 'present|array|max:500',
            'state.settings' => 'required|array',
            'query' => 'nullable|array',
        ]);

        // Only render browser-owned data. No production controller, save, job, or gateway is called.
        $user = $request->user();
        $previewUser = clone $user;
        $previewUser->role = $input['state']['role'] === 'ADMIN' ? 'MGR' : $input['state']['role'];
        Auth::guard()->setUser($previewUser);
        try {
            $request->request->remove('page');
            $request->json()->remove('page');
            $request->query->replace($input['query'] ?? []);
            $data = $views->make($input['state'], $input['page'], $input['id'] ?? null);
            $html = view('pages.website.'.TrialViewData::PAGES[$input['page']], $data)->render();

            return ($request->expectsJson() ? response()->json(['html' => $html]) : response($html))
                ->header('Cache-Control', 'no-store, private');
        } finally {
            Auth::guard()->setUser($user);
        }
    }
}
