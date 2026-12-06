<?php
namespace App\Http\Controllers\Auth;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
class AuthenticatedSessionController extends Controller
{
    public function create(){ return view('auth.login'); }
    public function store(Request $request)
    {
        $credentials=$request->validate(['email'=>['required','email'],'password'=>['required','string']]);
        if (!Auth::attempt($credentials + ['is_active'=>1], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email'=>'Email atau kata sandi salah, atau akun tidak aktif.']);
        }
        $user = Auth::user();
        if ($user && $user->employee && $user->employee->employment_status === 'Nonaktif') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw ValidationException::withMessages(['email'=>'Akun telah dinonaktifkan karena status kepegawaian tidak aktif.']);
        }
        $request->session()->regenerate();
        $this->writeAudit($user, 'login', $request);

        return redirect()->intended(route('dashboard'));
    }
    public function destroy(Request $request)
    {
        $user = Auth::user();
        Auth::logout();
        if ($user) {
            $this->writeAudit($user, 'logout', $request);
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    /**
     * Catat login/logout ke jejak audit supaya Laporan Akhir menampilkan
     * jumlah audit yang benar-benar terjadi, bukan 0.
     */
    private function writeAudit($user, string $action, Request $request): void
    {
        \Illuminate\Support\Facades\DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'module' => 'auth',
            'action' => $action,
            'record_id' => $user->id,
            'before_data' => null,
            'after_data' => json_encode(['email' => $user->email, 'role' => $user->role]),
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
