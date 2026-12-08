<?php

declare(strict_types=1);

namespace App\Modules\Applications\Http\Controllers;

use App\Modules\AI\Application\AiGateway;
use App\Modules\Applications\Application\Generators\CoverLetterWriter;
use App\Modules\Applications\Application\Queries\SuggestedCompanies;
use App\Modules\Applications\Application\ResumeBuilder;
use App\Modules\Applications\Http\Requests\SpontaneousLetterRequest;
use App\Modules\Identity\Application\Actions\GrantConsent;
use App\Modules\Identity\Domain\Enums\ConsentPurpose;
use App\Modules\Identity\Infrastructure\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Spontaneous applications: suggested companies and a letter the person sends themselves. */
final class SpontaneousController
{
    public function index(#[CurrentUser] User $user, SuggestedCompanies $companies, AiGateway $ai): Response
    {
        return Inertia::render('applications/Spontaneous', [
            'companies' => $companies->for($user),
            'ai' => ['ai_available' => $ai->available($user), 'ai_consented' => $user->hasConsented(ConsentPurpose::AiProcessing)],
        ]);
    }

    public function letter(SpontaneousLetterRequest $request, #[CurrentUser] User $user, SuggestedCompanies $companies, ResumeBuilder $resumes, CoverLetterWriter $writer, GrantConsent $grantConsent): RedirectResponse
    {
        // Only for a suggested company, so the AI is never asked about arbitrary text.
        $company = collect($companies->for($user))->firstWhere('company', $request->company());
        abort_if($company === null, 404);

        if ($request->boolean('use_ai')) {
            $grantConsent->handle($user, ConsentPurpose::AiProcessing);
        }

        $language = $user->locale ?? app()->getLocale();
        $letter = $writer->spontaneous($user, $resumes->for($user, $language), $company['company'], $company['skills'], $language, $request->boolean('use_ai'));

        if ($letter->aiError !== null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('interview_prep.practice.ai_unavailable', ['reason' => __("ai.errors.{$letter->aiError}")])]);
        }
        Inertia::flash('letter', [
            'company' => $company['company'],
            'text' => $letter->text,
            'warnings' => array_map(fn (array $warning): string => (string) __("quick_apply.warnings.{$warning['key']}", $warning['params']), $letter->warnings),
        ]);

        return back();
    }
}
