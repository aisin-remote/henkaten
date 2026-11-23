<?php

namespace App\Http\Controllers;

use App\Models\Origin;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\DashboardNotifier;
use App\Services\WhatsAppGroups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OriginController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->canManageOrigins(), 403);

        return view('pages.website.origins', [
            'pageTitle' => 'Master Origin',
            'origins' => Origin::withCount(['line', 'employee'])->orderBy('name')->get(),
            'whatsappGroups' => WhatsAppGroups::all(includeInactive: true),
        ]);
    }

    public function updateWhatsApp(Request $request, Origin $origin): RedirectResponse
    {
        abort_unless($request->user()->canManageOrigins(), 403);
        if (is_string($request->input('whatsapp_group_id'))) {
            $groupId = trim($request->input('whatsapp_group_id'));
            if (preg_match('/\A[0-9]+(?:-[0-9]+)?\z/', $groupId)) {
                $groupId .= '@g.us';
            }
            $request->merge(['whatsapp_group_id' => $groupId]);
        }
        $request->merge(['whatsapp_origin_id' => $origin->id]);
        $validated = $request->validateWithBag('originWhatsApp', [
            'whatsapp_group_id' => ['nullable', 'string', 'max:100', 'regex:/\A[0-9]+(?:-[0-9]+)?(?:@g\.us)?\z/'],
        ], ['whatsapp_group_id.regex' => 'Gunakan ID grup berupa angka, boleh diakhiri @g.us.',
            'whatsapp_group_id.max' => 'ID grup maksimal 100 karakter.',
            'whatsapp_group_id.string' => 'ID grup harus berupa teks.']);
        $groupId = $validated['whatsapp_group_id'] ?? '';
        SystemSetting::updateOrCreate(
            ['origin_id' => $origin->id, 'key' => SystemSetting::WHATSAPP_GROUP_ID],
            ['value' => $groupId]
        );

        return redirect()->route('origins.index')->with('success', "Pengaturan WhatsApp {$origin->name} berhasil disimpan.");
    }

    public function store(Request $request): RedirectResponse
    {
        $admin = $request->user();
        abort_unless($admin->canManageOrigins(), 403);

        if (is_string($request->input('name'))) {
            $request->merge(['name' => mb_strtoupper(trim($request->input('name')))]);
        }

        $validated = $request->validateWithBag('originCreation', [
            'name' => ['required', 'string', 'max:100'],
        ], [
            'name.required' => 'Isi nama origin.',
            'name.string' => 'Nama origin harus berupa teks.',
            'name.max' => 'Nama origin maksimal 100 karakter.',
        ]);
        $name = $validated['name'];

        DB::transaction(function () use ($admin, $name) {
            // Only this account can create origins, so locking it serializes duplicate checks and access updates.
            $account = User::query()->lockForUpdate()->findOrFail($admin->getKey());
            abort_unless($account->canManageOrigins(), 403);

            if (Origin::pluck('name')->contains(fn ($existing) => mb_strtoupper(trim($existing)) === $name)) {
                throw ValidationException::withMessages(['name' => 'Nama origin sudah terdaftar.'])
                    ->errorBag('originCreation')->redirectTo(route('origins.index'));
            }

            $origin = Origin::create(['name' => $name]);
            $account->origin_id = json_encode([...$account->daftarOrigin(), $origin->id], JSON_THROW_ON_ERROR);
            $account->save();
        });

        return redirect()->route('origins.index')->with('success', "Origin {$name} berhasil ditambahkan.");
    }

    public function updateStatus(Request $request, string $origin, DashboardNotifier $notifier): RedirectResponse
    {
        abort_unless($request->user()->canManageOrigins(), 403);
        $request->validate(['is_active' => ['required', 'boolean']]);

        $record = Origin::findOrFail($origin);
        $active = $request->boolean('is_active');
        Origin::whereKey($record->id)->update(['is_active' => $active]);
        $notifier->afterCommit();

        $action = $active ? 'diaktifkan' : 'dinonaktifkan';
        $response = redirect()->route('origins.index')->with('success', "Origin {$record->name} berhasil {$action}.");
        if (! $active && $request->cookie('origin') === $record->id) {
            $response->withCookie(cookie()->forget('origin'));
        }

        return $response;
    }
}
