<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function show(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'account_type' => ['required', 'in:individual,huit_student,b2b'],
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:32'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'student_or_staff_code' => ['nullable', 'required_if:account_type,huit_student', 'string', 'max:64'],
            'faculty_or_lab' => ['nullable', 'string', 'max:150'],
            'company_name' => ['nullable', 'required_if:account_type,b2b', 'string', 'max:200'],
            'tax_code' => ['nullable', 'required_if:account_type,b2b', 'string', 'max:32'],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
            'terms' => ['accepted'],
        ]);

        $this->authService->register($validated, $request);

        return redirect('/verify-email')->with('status', 'Tài khoản đã được tạo. Vui lòng kiểm tra email để xác thực tài khoản.');
    }
}
