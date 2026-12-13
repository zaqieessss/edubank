<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::query();

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $users = $query->orderBy('id', 'desc')->paginate(15)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function create()
    {
        return view('admin.users.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:100'],
            'email'    => ['required', 'email', 'max:100', 'unique:users,email'],
            'password' => [
                'required', 
                'string', 
                \Illuminate\Validation\Rules\Password::min(12)->letters()->mixedCase()->numbers()->symbols()
            ],
            'role'     => ['required', 'in:admin,teller,saver'],
            'status'   => ['required', 'in:active,inactive'],
        ], [
            'email.unique' => 'Email sudah digunakan oleh pengguna lain.',
            'password.min' => 'Password minimal 12 karakter dan wajib kombinasi huruf besar, huruf kecil, angka, serta simbol.',
        ]);

        $validated['password'] = Hash::make($validated['password']);

        User::create($validated);

        return redirect()->route('admin.users.index')->with('success', "Akun pengguna {$validated['name']} berhasil dibuat.");
    }

    public function edit(User $user)
    {
        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:100'],
            'email'    => ['required', 'email', 'max:100', 'unique:users,email,' . $user->id],
            'password' => [
                'nullable', 
                'string', 
                \Illuminate\Validation\Rules\Password::min(12)->letters()->mixedCase()->numbers()->symbols()
            ],
            'role'     => ['required', 'in:admin,teller,saver'],
            'status'   => ['required', 'in:active,inactive'],
        ], [
            'password.min' => 'Password minimal 12 karakter dan wajib kombinasi huruf besar, huruf kecil, angka, serta simbol.',
        ]);

        if (!empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $user->update($validated);

        return redirect()->route('admin.users.index')->with('success', "Akun pengguna {$user->name} berhasil diperbarui.");
    }

    public function destroy(User $user)
    {
        // Protect against deleting self or accounts with transaction records (ON DELETE RESTRICT)
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri saat sedang login.');
        }

        if ($user->transactions()->exists() || $user->tellerDailyClosings()->exists() || $user->saver()->exists()) {
            return back()->with('error', 'Gagal menghapus! Pengguna ini memiliki riwayat transaksi/audit perbankan (ON DELETE RESTRICT).');
        }

        $user->delete();

        return back()->with('success', 'Akun pengguna berhasil dihapus.');
    }
}
