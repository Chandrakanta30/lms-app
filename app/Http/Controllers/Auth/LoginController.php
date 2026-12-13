<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\TrainingDeadlineReminderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function showLoginForm()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'corporate_id'  => 'required|string',  // userid changes to corporate_id 
            'password' => 'required|string',
        ]);

        if (Auth::attempt($credentials + ['status' => 'active'])) {
            $request->session()->regenerate();
            $request->session()->forget('url.intended');

            app(TrainingDeadlineReminderService::class)->createForUser(Auth::user());

            return redirect()->route('dashboard');
        }

        return back()->withErrors([
            'corporate_id' => 'The provided credentials do not match our records.',
        ])->onlyInput('corporate_id');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/login');
    }
}
