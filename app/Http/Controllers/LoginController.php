<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Traits\ThrottlesLogins;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    use ThrottlesLogins;
    
    public function index()
    {
        return view('pages.auth.login');
    }

    public function authenticate(Request $request)
    {
        // Validasi data yang diterima dari formulir login
        $credentials = $request->validate([
            'npk' => 'required|string',
            'password' => 'required|string',
        ]);

        // Lakukan proses otentikasi
        if ($this->hasTooManyLoginAttempts($request)) {
            // If too many attempts, send the lockout response
            return $this->sendLockoutResponse($request);
        }   

        // Lakukan proses otentikasi
        if (Auth::attempt($credentials)) {
            // Reset the login attempts since authentication succeeded
            $this->clearLoginAttempts($request);

            /*
             * Keputusan ini HARUS memakai nilai mentah, bukan accessor:
             * accessor sengaja menyelesaikan multi-origin memakai cookie, dan
             * cookie sisa sesi sebelumnya akan membuat pengguna multi-origin
             * langsung masuk dashboard tanpa sempat memilih plant.
             */
            $daftarOrigin = json_decode(auth()->user()->getRawOriginal('origin_id'), true);

            if (is_array($daftarOrigin) && count($daftarOrigin) >= 2) {
                // sesi baru: pilihan plant lama dibuang supaya Portal yang menentukan
                return redirect()->intended('/portal')->withCookie(cookie()->forget('origin'));
            }

            // Otentikasi berhasil
            return redirect()->intended("/dashboard");
        }

        // Increment login attempts since authentication failed
        $this->incrementLoginAttempts($request);

        // Otentikasi gagal
        return redirect("/login")->with('error', 'Invalid login credentials');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Pilihan plant ikut dibuang dari sisi server. JS di layout juga
        // menghapusnya, tapi itu tidak jalan kalau sesi berakhir tanpa klik
        // tombol keluar (timeout, logout paksa) — dan cookie yang tertinggal
        // membuat pengguna berikutnya mewarisi plant orang sebelumnya.
        return redirect()->route('login.index')->withCookie(cookie()->forget('origin'));
    }
}
