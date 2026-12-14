<?php

namespace App\Http\Controllers;

use App\Enums\UserType;
use App\Exceptions\PritomnostAccountNeedsLinking;
use App\Mail\SimpleMail;
use App\Models\InvitationLink;
use App\Models\PritomnostUser;
use App\Models\User;
use App\Rules\EmailAddress;
use App\Support\InvitationOutcome;
use Carbon\Carbon;
use Exception;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Str;


class UserController extends Controller
{
    /** Fields that must not travel back to the form through the session. */
    private const NEVER_FLASHED_BACK = ['password', 'password_confirmation'];

    private const ADDRESS_SEPARATOR = ';';

    private const DAYS_AN_INVITATION_IS_VALID = 7;

    private const LOGIN_FAILED = 'Zadané meno alebo heslo nie sú správne, alebo je váš účet deaktivovaný.';

    private const ACCOUNT_NEEDS_LINKING = 'Váš účet treba prepojiť s Dochádzkou, obráťte sa na sekretariát.';

    /**
     * Display the registration form to the holder of a valid invitation link.
     *
     * @param Request $request
     * @return View
     */
    public function create(Request $request): View
    {
        $link = $this->validInvitationFor($request);

        return view('users.register', ['email' => $link->email, 'token' => $link->token]);
    }

    /**
     * Process the data submitted from the registration form and create a new user.
     *
     * @param Request $request
     * @return RedirectResponse
     * @throws Exception
     */
    public function store(Request $request): RedirectResponse
    {
        $link = $this->validInvitationFor($request);

        if (User::where('email', $link->email)->exists()) {
            return redirect()->back()
                ->withErrors(['email' => 'Pole e-mail už bolo zaregistrované.'])
                ->withInput($request->except(self::NEVER_FLASHED_BACK));
        }
        $customMessages = [
            'required' => 'Pole :attribute je povinné.',
            'string' => 'Pole :attribute musí byť reťazec.',
            'max' => 'Pole :attribute môže mať maximálne :max znakov.',
            'email' => 'Pole :attribute musí byť platná e-mailová adresa.',
            'unique' => 'Pole :attribute už bolo zaregistrované.',
            'confirmed' => 'Potvrdenie :attribute sa nezhoduje.',
            'min' => 'Pole :attribute musí obsahovať aspoň :min znakov.',
        ];
        $customAttributes = [
            'first_name' => 'meno',
            'last_name' => 'priezvisko',
            'email' => 'e-mail',
            'password' => 'heslo',
            'username' => 'prihlasovacie meno',
        ];

        $validUserTypes = implode(',', [UserType::EXTERN->value, UserType::STUDENT->value]);
        $validator = Validator::make(
            $request->all(),
            [
                'first_name' => 'required|string|max:50',
                'last_name' => 'required|string|max:50',
                'username' => 'required|string|max:255|unique:users,username|unique:\App\Models\PritomnostUser,username',
                'password' => 'required|string|min:8|max:255|confirmed',
                'user_types' => 'required|in:' . $validUserTypes
            ],
            $customMessages,
            $customAttributes
        );

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput($request->except(self::NEVER_FLASHED_BACK));
        }

        $user = User::create([
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'personal_id' => $request->user_types == UserType::STUDENT->value ? '10790002' : '10790004',
            'email' => $link->email,
            'username' => $request->username,
            'password' => Hash::make($request->password)
        ]);

        $user->user_type = UserType::from($request->user_types);
        $user->assignRole('traveller');

        $user->save();

        // Invalidate the token used for this registration
        $link->used = true;
        $link->save();

        return redirect()->route('homepage')->with('message', 'Vaša registrácia prebehla úspešne.');
    }

    /**
     * Find the invitation identified by the token in the request; refuse the request without one.
     *
     * @param Request $request
     * @return InvitationLink
     */
    private function validInvitationFor(Request $request): InvitationLink
    {
        return InvitationLink::findValid($request->input('token')) ?? abort(403, 'Invalid token');
    }

    /**
     * Log the user out of the application.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('homepage')->with('message', 'Boli ste úspešne odhlásená/ný.');
    }

    /**
     * Authenticate the user.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function authenticate(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['username' => 'required|string', 'password' => 'required|string']);
        try {
            SynchronizationController::syncSingleUser($credentials['username']);
        } catch (PritomnostAccountNeedsLinking $needsLinking) {
            return self::refuseLoginUntilLinked($credentials, $needsLinking);
        }
        $user = User::where('username', $credentials['username'])
                ->where('status', 1)->first();

        if ($user && Auth::attempt($credentials)) {
            $request->session()->regenerate();
            return redirect()->route('homepage')->with('message', 'Boli ste úspešne prihlásená/ný.');
        }

        return back()->with('message', self::LOGIN_FAILED);
    }

    /**
     * Only someone who knows the Pritomnost password learns that the account needs linking;
     * anyone else gets the usual failure, so the notice does not reveal which usernames exist.
     * password_verify (not Hash::check) because one Pritomnost account has a non-bcrypt hash (O46).
     */
    private static function refuseLoginUntilLinked(array $credentials, PritomnostAccountNeedsLinking $needsLinking): RedirectResponse
    {
        $pritomnostPassword = PritomnostUser::where('username', $credentials['username'])->value('password');

        if (!password_verify($credentials['password'], (string) $pritomnostPassword)) {
            return back()->with('message', self::LOGIN_FAILED);
        }

        Log::warning($needsLinking->getMessage());
        return back()->with('warning', self::ACCOUNT_NEEDS_LINKING);
    }

    /** Translate URL from local to one that can be accessed from Internet, example:
     *    http://localhost:8097/some/link/to/click -> https://kempelen.dai.fmph.uniba.sk/cesty/some/link/to/click
     *
     * @param a URL to be translated
     * @Return a translated URL
     */
    private function htmlReverseProxy($url)
    {
        return str_replace("http://localhost:8097", "https://kempelen.dai.fmph.uniba.sk/cesty", $url);
    }

    /**
     * Generate and send an invitation link to multiple external employees.
     * An address that already has an account is not invited (the secretariat is told whether to activate it);
     * an earlier invitation of the same address is renewed with a new link instead of inserted again.
     *
     * @param Request $request
     * @return RedirectResponse
     * @throws Exception
     */
    public function invite(Request $request): RedirectResponse
    {
        $outcome = new InvitationOutcome();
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

        $link = InvitationLink::firstOrNew(['email' => $email]);
        $isRenewal = $link->exists;
        $link->fill([
            'token' => bin2hex(random_bytes(10)),
            'expires_at' => Carbon::now()->addDays(self::DAYS_AN_INVITATION_IS_VALID),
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
        $url = $this->htmlReverseProxy(route('user.register', ['token' => $link->token]));
        $messageText = "Pre registráciu kliknite na tento odkaz: " . $url;

        Mail::to($link->email)->send(
            new SimpleMail($messageText, $link->email, 'emails.registration_externist', 'Pracovné cesty - registrácia')
        );
    }

    /**
     * Process password reset request and send reset link
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function forgotPassword(Request $request): RedirectResponse
    {
        $request->validate(['email' => EmailAddress::rules()]);

        $user = User::where('email', $request->input('email'))->first();
        if ($user && !$user->user_type->isExternal()) {
            return redirect()->route('homepage')
                ->with('warning', 'Vaše heslo nemôže byť zmenené v Pracovných cestách kvôli vášmu existujúcemu účtu v Prítomnosti.');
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
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function resetPassword(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => 'required|string',
            'email' => EmailAddress::rules(),
            'password' => 'required|string|min:8|confirmed',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            static function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password)
                ])->setRememberToken(Str::random(60));

                $user->save();

                event(new PasswordReset($user));
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('homepage')->with('status', __($status))
            : back()->withErrors(['email' => [__($status)]]);
    }

    public function activateUser(Request $request): RedirectResponse
    {
        $userId = $request['user'];
        $user = $userId ? User::find($userId) : null;
        if($user == null){
            $message = "Vybraný používteľ neexistuje.";
        }else{
            if(User::activateUserWithId($userId)){
                $message = "Používateľ bol úspešne aktivovaný.";
            }else{
                $message = "Používateľa sa nepodarilo aktivovať.";
            }
        }
        return redirect()->route('homepage',['inactive'=>$request['inactive'], 'sort'=>$request['sort']])->with('message',$message);
    }

    public function deactivateUser(Request $request): RedirectResponse
        {
            $currentUserId = Auth::user()->id;
            $userId = $request['user'];
            $user = $userId ? User::find($userId) : null;
            if($user == null){
                $message = "Vybraný používteľ neexistuje.";
            }else if($userId == $currentUserId){
                $message = "Nemôžete deaktivovať svoj vlastný účet.";
            }else{
                if(User::deactivateUserWithId($userId)){
                    $message = "Používateľ bol úspešne deaktivovaný.";
                }else{
                    $message = "Používateľa sa nepodarilo deaktivovať.";
                }
            }
            return redirect()->route('homepage',['inactive'=>$request['inactive'], 'sort'=>$request['sort']])->with('message',$message);
        }
}
