<?php

namespace App\Http\Controllers\Auth;

use App\Domains\Auth\Actions\RegisterUserAction;
use App\Domains\Auth\DTOs\RegisterUserDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterUserRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('Auth/Register', [
            'referralCode' => $request->query('ref'),
        ]);
    }

    /**
     * Handle an incoming registration request.
     */
    public function store(RegisterUserRequest $request, RegisterUserAction $registerUserAction): RedirectResponse
    {
        $data = $request->validated();

        $dto = RegisterUserDTO::fromArray($data, 'investor');
        $user = $registerUserAction->execute($dto);

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }
}
