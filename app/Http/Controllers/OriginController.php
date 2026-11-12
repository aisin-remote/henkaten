<?php

namespace App\Http\Controllers;

use App\Models\Origin;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OriginController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $admin = $request->user();
        abort_unless($admin->canCreateOrigin(), 403);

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
            abort_unless($account->canCreateOrigin(), 403);

            if (Origin::pluck('name')->contains(fn ($existing) => mb_strtoupper(trim($existing)) === $name)) {
                throw ValidationException::withMessages(['name' => 'Nama origin sudah terdaftar.'])
                    ->errorBag('originCreation')->redirectTo(route('portal'));
            }

            $origin = Origin::create(['name' => $name]);
            $account->origin_id = json_encode([...$account->daftarOrigin(), $origin->id], JSON_THROW_ON_ERROR);
            $account->save();
        });

        return redirect()->route('portal')->with('originCreated', "Origin {$name} berhasil ditambahkan.");
    }
}
