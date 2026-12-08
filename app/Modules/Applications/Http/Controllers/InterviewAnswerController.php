<?php

declare(strict_types=1);

namespace App\Modules\Applications\Http\Controllers;

use App\Modules\AI\Application\AiGateway;
use App\Modules\Applications\Application\Actions\GiveAnswerFeedback;
use App\Modules\Applications\Application\Actions\ReviewMockInterview;
use App\Modules\Applications\Application\Actions\SaveInterviewAnswer;
use App\Modules\Applications\Application\Generators\InterviewPrepBuilder;
use App\Modules\Applications\Domain\Enums\InterviewPrepStatus;
use App\Modules\Applications\Http\Requests\AnswerFeedbackRequest;
use App\Modules\Applications\Http\Requests\SaveInterviewAnswerRequest;
use App\Modules\Applications\Infrastructure\Models\Application;
use App\Modules\Applications\Infrastructure\Models\InterviewAnswer;
use App\Modules\Applications\Infrastructure\Models\InterviewSession;
use App\Modules\Identity\Domain\Enums\ConsentPurpose;
use App\Modules\Identity\Infrastructure\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Practising the questions of an interview pack: answers are private notes, feedback is optional. */
final class InterviewAnswerController
{
    /** A comfortable time to answer out loud or in writing; shown as a guide, never enforced. */
    private const int SECONDS_PER_ANSWER = 180;

    public function update(SaveInterviewAnswerRequest $request, Application $application, SaveInterviewAnswer $save): RedirectResponse
    {
        Gate::authorize('update', $application);
        $application->load('interviewPrep');
        abort_if(SaveInterviewAnswer::questionFor($application, $request->key()) === null, 404);

        $save->handle($application, $request->key(), $request->answer());

        return back();
    }

    /** The mock interview: the pack's questions one at a time. */
    public function mock(Application $application, #[CurrentUser] User $user, AiGateway $ai): Response|RedirectResponse
    {
        Gate::authorize('update', $application);
        $application->load('job', 'interviewPrep', 'interviewAnswers');
        $prep = $application->interviewPrep;

        if ($prep === null || $prep->status !== InterviewPrepStatus::Ready || $prep->content === null) {
            return to_route('applications.interview-prep.show', $application);
        }

        return Inertia::render('applications/MockInterview', [
            'application' => ['id' => $application->id],
            'job' => ['title' => $application->job->title, 'company' => $application->job->company],
            'questions' => array_map(fn (array $question): array => [
                'key' => SaveInterviewAnswer::keyOf($question['question']),
                'category' => $question['category'],
                'question' => $question['question'],
            ], InterviewPrepBuilder::mockQuestions($prep->content['questions'])),
            'answers' => $application->interviewAnswers->mapWithKeys(fn (InterviewAnswer $answer): array => [$answer->question_key => [
                'answer' => $answer->answer,
                'feedback' => $answer->feedback,
                'feedback_source' => $answer->feedback_source?->value,
            ]])->all(),
            'secondsPerAnswer' => self::SECONDS_PER_ANSWER,
            'ai' => ['ai_available' => $ai->available($user), 'ai_consented' => $user->hasConsented(ConsentPurpose::AiProcessing)],
            'sessions' => InterviewSession::query()->where('application_id', $application->id)->latest('id')->limit(10)->get()
                ->map(fn (InterviewSession $session): array => [
                    'id' => $session->id,
                    'score' => $session->score,
                    'answered' => $session->answered,
                    'total' => $session->total,
                    'items' => $session->content,
                    'created_at' => $session->created_at->toIso8601String(),
                ])->all(),
        ]);
    }

    public function review(AnswerFeedbackRequest $request, Application $application, ReviewMockInterview $review): RedirectResponse
    {
        Gate::authorize('update', $application);

        $this->warnIfAiFailed($review->handle($application, $request->boolean('use_ai')));

        return back();
    }

    public function feedback(AnswerFeedbackRequest $request, Application $application, GiveAnswerFeedback $give): RedirectResponse
    {
        Gate::authorize('update', $application);

        $result = $give->handle($application, [$request->key()], $request->boolean('use_ai'));
        abort_if($result['graded'] === 0, 404);

        $this->warnIfAiFailed($result['aiError']);

        return back();
    }

    private function warnIfAiFailed(?string $reason): void
    {
        if ($reason !== null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('interview_prep.practice.ai_unavailable', ['reason' => __("ai.errors.{$reason}")])]);
        }
    }
}
