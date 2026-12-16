<?php

namespace App\Http\Controllers;

use App\Enums\UserStatus;
use App\Http\Requests\Users\ChangeRolesRequest;
use App\Http\Requests\Users\UpdatePersonRequest;
use App\Models\PritomnostUser;
use App\Models\User;
use App\Services\PritomnostGateway;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The people with an account, for who manages them: the list, the card of a person and their roles. */
class PeopleController extends Controller
{
    private const DEACTIVATED = 'deactivated';

    public function index(Request $request): View
    {
        $showsDeactivated = $request->query('status') === self::DEACTIVATED;
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        return view('people.index', [
            'people' => User::with('roles')
                ->where('status', $showsDeactivated ? UserStatus::INACTIVE : UserStatus::ACTIVE)
                ->when($search !== '', static fn (Builder $people) => self::search($people, $search))
                ->orderBy('last_name')->orderBy('first_name')->get(),
            'showsDeactivated' => $showsDeactivated,
            'search' => $search,
        ]);
    }

    public function edit(User $person, PritomnostGateway $pritomnost): View
    {
        return view('people.edit', [
            'person' => $person,
            'isKeptByPritomnost' => $pritomnost->knows($person),
        ]);
    }

    public function update(UpdatePersonRequest $request, User $person): RedirectResponse
    {
        $person->update($request->card());
        $saved = redirect()->route('people.edit', $person)->with('message', __('Údaje boli uložené.'));

        return $person->wasChanged('personal_id') && $person->pritomnostUser !== null
            ? $saved->with('warning', self::ownerOfNumber($person->pritomnostUser))
            : $saved;
    }

    /** The number is typed by hand: naming its owner lets a typo that hits somebody else be seen at once. */
    private static function ownerOfNumber(PritomnostUser $owner): string
    {
        return __('Osobné číslo :number patrí v Prítomnosti osobe :name.', ['number' => $owner->personal_id, 'name' => $owner->name.' '.$owner->surname]);
    }

    public function activate(User $person): RedirectResponse
    {
        $person->activate();

        return redirect()->route('people.edit', $person)->with('message', __('Účet bol aktivovaný.'));
    }

    public function deactivate(Request $request, User $person): RedirectResponse
    {
        if ($person->is($request->user())) {
            return redirect()->route('people.edit', $person)->with('message', __('Nemôžete deaktivovať svoj vlastný účet.'));
        }
        $person->deactivate();

        return redirect()->route('people.edit', $person)->with('message', __('Účet bol deaktivovaný.'));
    }

    public function changeRoles(ChangeRolesRequest $request, User $person): RedirectResponse
    {
        $person->changeRoles($request->roles());

        return redirect()->route('people.edit', $person)->with('message', __('Roly boli uložené.'));
    }

    /** Every typed word is in the name, the login or the e-mail. */
    private static function search(Builder $people, string $search): void
    {
        foreach (preg_split('/\s+/', $search) as $word) {
            $people->whereAny(['first_name', 'last_name', 'username', 'email'], 'like', '%'.$word.'%');
        }
    }
}
