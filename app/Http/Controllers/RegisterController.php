<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Origin;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RegisterController extends Controller
{
    public function index()
    {
        return view('pages.auth.register',[
            'origins' => Origin::active()->get(),
        ]);
    }

    public function store(Request $request)
    {
        // Validasi data yang diterima dari formulir pendaftaran
        $request->validate([
            'name' => 'required|string|max:255',
            'npk' => ['required', 'string', 'max:255', 'unique:users', Rule::notIn([User::SYSTEM_ADMIN_NPK])],
            'role' => 'required|string|max:255',
            'origin_id' => 'required|array|max:255',
            'origin_id.*' => 'required|string|distinct',
            'password' => 'required|string|min:6|confirmed', // 'confirmed' memastikan cocok dengan konfirmasi password
            'password_confirmation' => 'required|string|min:6|same:password',
        ]);

        $originIds = array_values($request->input('origin_id'));
        $password = bcrypt($request->input('password'));

        DB::transaction(function () use ($request, $originIds, $password) {
            // Hold the selected origins until the access list has been saved.
            $available = Origin::active()->whereKey($originIds)->orderBy('id')->sharedLock()->pluck('id')->all();
            if (array_diff($originIds, $available)) {
                throw ValidationException::withMessages(['origin_id' => 'Salah satu origin sudah tidak tersedia.']);
            }

            $user = new User();
            $user->id = Str::uuid();
            $user->name = $request->input('name');
            $user->role = $request->input('role');
            $user->origin_id = json_encode($originIds, JSON_THROW_ON_ERROR);
            $user->npk = $request->input('npk');
            $user->password = $password;
            $user->save();
        }, 3);

        // Redirect ke halaman login atau sesuaikan dengan halaman yang Anda inginkan
        return redirect("/login")->with('success', 'Registration successful. You can now login.');
    }
}
