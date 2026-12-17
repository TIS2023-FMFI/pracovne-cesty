<?php

namespace App\Http\Controllers;

use App\Enums\Codebook;
use App\Http\Requests\Codebooks\SaveCodebookItemRequest;
use App\Http\Requests\Codebooks\UpdateDeadlinesRequest;
use App\Support\Deadlines;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** "Zoznamy a lehoty" (2B.5): the choices of the trip form and the deadlines, kept by the secretariat. */
class CodebookController extends Controller
{
    public function index(): View
    {
        return view('codebooks.index', [
            'codebooks' => Codebook::cases(),
            'deadlines' => Deadlines::all(),
        ]);
    }

    public function store(SaveCodebookItemRequest $request, Codebook $codebook): RedirectResponse
    {
        $request->filledItem()->save();

        return $this->backTo($codebook->value)->with('message', __('Položka bola pridaná.'));
    }

    public function update(SaveCodebookItemRequest $request, Codebook $codebook): RedirectResponse
    {
        $request->filledItem()->save();

        return $this->backTo($codebook->value)->with('message', __('Položka bola uložená.'));
    }

    public function updateDeadlines(UpdateDeadlinesRequest $request): RedirectResponse
    {
        Deadlines::store($request->validated());

        return $this->backTo('lehoty')->with('message', __('Lehoty boli uložené.'));
    }

    private function backTo(string $section): RedirectResponse
    {
        return redirect()->to(route('codebooks.index').'#'.$section);
    }
}
