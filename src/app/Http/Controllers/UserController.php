<?php

namespace App\Http\Controllers;

use App\Accounts\Login;
use App\Enums\Language;
use App\Enums\LoginOutcome;
use App\Enums\UserType;
use App\Http\Requests\Users\ForgotPasswordRequest;
use App\Http\Requests\Users\LoginRequest;
use App\Http\Requests\Users\RegisterUserRequest;
use App\Http\Requests\Users\ResetPasswordRequest;
use App\Mail\SimpleMail;
use App\Models\InvitationLink;
use App\Models\PritomnostUser;
use App\Models\User;
use App\Rules\EmailAddress;
use App\Services\PritomnostGateway;
use App\Support\Deadlines;
use App\Support\InvitationOutcome;
use App\Support\PublicAddress;
use Carbon\Carbon;
use Exception;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Str;

class UserController extends Controller
{
    private const ADDRESS_SEPARATOR = ';';

    private const INVITATION_SUBJECT = 'Pracovné cesty - registrácia / Business trips - registration';

    /**
     * Display the registration form to the holder of a valid invitation link.
     */
    public function create(Request $request): View
    {
        $link = $this->validInvitationFor($request);

        return view('users.register', ['email' => $link->email, 'token' => $link->token]);
    }

    /**
     * Process the data submitted from the registration form and create a new user.
     *
     * @throws Exception
     */
    public function store(RegisterUserRequest $request): RedirectResponse
    {
        $link = $request->invitation();
        $form = $request->validated();

        $user = User::create([
            'first_name' => $form['first_name'],
            'last_name' => $form['last_name'],
            'email' => $link->email,
            'username' => $form['username'],
            'password' => Hash::make($form['password']),
        ]);

        $user->user_type = UserType::from($form['user_types']);
        $user->language = Language::switchedTo($request);

        $user->save();

        // Invalidate the token used for this registration
        $link->used = true;
        $link->save();

        return redirect()->route('homepage')->with('message', __('Vaša registrácia prebehla úspešne.'));
    }

    /**
     * Find the invitation identified by the token in the request; refuse the request without one.
     */
    private function validInvitationFor(Request $request): InvitationLink
    {
        return InvitationLink::findValid($request->input('token')) ?? abort(response()->view('users.invitation-invalid', [], 403));
    }

    /**
     * Log the user out of the application.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('homepage')->with('message', __('Odhlásenie prebehlo úspešne.'));
    }

    /**
     * Authenticate the user.
     */
    public function authenticate(LoginRequest $request, Login $login): RedirectResponse
    {
        $outcome = $login->attempt($request->validated('username'), $request->validated('password'), $request->boolean('remember'));

        if ($outcome === LoginOutcome::LOGGED_IN) {
            $request->session()->regenerate();

            // Already in the language of the account, which may differ from the one of the login form
            return redirect()->intended(route('homepage'))->with('message', Language::of($request)->during($outcome->message(...)));
        }

        return back()->with($outcome === LoginOutcome::REFUSED ? 'message' : 'warning', $outcome->message());
    }

    /**
     * Generate and send an invitation link to multiple external employees.
     * An address that already has an account is not invited (the secretariat is told whether to activate it);
     * an earlier invitation of the same address is renewed with a new link instead of inserted again.
     *
     * @throws Exception
     */
    public function invite(Request $request): RedirectResponse
    {
        $outcome = new InvitationOutcome;
        foreach (self::distinctAddresses((string) $request->input('email')) as $email) {
            $this->inviteAddress($email, $outcome);
        }

        return back()->with($outcome->flash());
    }

    /**
     * The addresses separated by semicolons, each once. E-mail addresses are compared regardless of letter case,
     * as the database does (utf8mb4_unicode_ci, unique key on invitation_links.email).
     *
     * @return string[]
     */
    private static function distinctAddresses(string $input): array
    {
        return collect(explode(self::ADDRESS_SEPARATOR, $input))
            ->map(fn (string $email) => trim($email))
            ->reject(fn (string $email) => $email === '')
            ->unique(fn (string $email) => mb_strtolower($email))
            ->values()
            ->all();
    }

    private function inviteAddress(string $email, InvitationOutcome $outcome): void
    {
        if (Validator::make(['email' => $email], ['email' => EmailAddress::rules()])->fails()) {
            $outcome->malformed($email);

            return;
        }

        $user = User::where('email', $email)->first();
        if ($user !== null) {
            if ($user->isActive()) {
                $outcome->hasActiveAccount($email);
            } else {
                $outcome->hasDeactivatedAccount($email);
            }

            return;
        }

        if (PritomnostUser::withEmailLogsIn($email)) {
            $outcome->logsInWithPritomnost($email);

            return;
        }

        $link = InvitationLink::firstOrNew(['email' => $email]);
        $isRenewal = $link->exists;
        $link->fill([
            'token' => bin2hex(random_bytes(10)),
            'expires_at' => Carbon::now()->addDays(Deadlines::invitationValidDays()),
            'used' => false,
        ])->save();

        $this->sendInvitation($link);
        if ($isRenewal) {
            $outcome->renewed($link->email);
        } else {
            $outcome->invited($link->email);
        }
    }

    private function sendInvitation(InvitationLink $link): void
    {
        $url = PublicAddress::of(route('user.register', ['token' => $link->token]));

        // The template writes the invitation in every language
        $mail = new SimpleMail($url, $link->email, 'emails.registration_externist', self::INVITATION_SUBJECT);

        Mail::to($link->email)->send($mail);
    }

    /**
     * Process password reset request and send reset link
     */
    public function forgotPassword(ForgotPasswordRequest $request, PritomnostGateway $pritomnost): RedirectResponse
    {
        $user = User::where('email', $request->input('email'))->first();
        if ($user && $pritomnost->knows($user)) {
            return redirect()->route('homepage')
                ->with('warning', __('Prihlasujete sa heslom z Prítomnosti, zmeniť ho možno len tam: :url. Ak ho neviete, obráťte sa na sekretariát.', ['url' => config('cesty.pritomnost_profile_url')]));
        }

        $status = Password::sendResetLink(
            $request->only('email')
        );

        return $status === Password::RESET_LINK_SENT
            ? back()->with(['status' => __($status)])
            : back()->withErrors(['email' => __($status)]);
    }

    /**
     * Reset password for the given user
     */
    public function resetPassword(ResetPasswordRequest $request): RedirectResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            static function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->setRememberToken(Str::random(60));

                $user->save();

                event(new PasswordReset($user));
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('homepage')->with('status', __($status))
            : back()->withErrors(['email' => [__($status)]]);
    }
}
