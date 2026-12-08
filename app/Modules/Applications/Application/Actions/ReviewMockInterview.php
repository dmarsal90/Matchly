<?php

declare(strict_types=1);

namespace App\Modules\Applications\Application\Actions;

use App\Modules\Applications\Application\Generators\InterviewPrepBuilder;
use App\Modules\Applications\Domain\Enums\ContentSource;
use App\Modules\Applications\Infrastructure\Models\Application;
use App\Modules\Applications\Infrastructure\Models\InterviewAnswer;
use App\Modules\Applications\Infrastructure\Models\InterviewSession;

/**
 * Closes a mock interview: grades the answered questions and keeps the whole
 * session, so later attempts can be compared with it.
 */
final readonly class ReviewMockInterview
{
    public function __construct(private GiveAnswerFeedback $feedback) {}

    /**
     * @return string|null why the AI could not grade, when it was asked to
     */
    public function handle(Application $application, bool $useAi): ?string
    {
        $application->loadMissing('interviewPrep');
        $questions = InterviewPrepBuilder::mockQuestions($application->interviewPrep?->content['questions'] ?? []);
        $keys = array_map(fn (array $question): string => SaveInterviewAnswer::keyOf($question['question']), $questions);
        $answers = fn () => InterviewAnswer::query()->where('application_id', $application->id)->whereIn('question_key', $keys)->get()->keyBy('question_key');

        // Unchanged answers keep their grade, unless an AI one is asked for and they only have the plain checks.
        $pending = $answers()
            ->filter(fn (InterviewAnswer $answer): bool => ! isset($answer->feedback['score']) || ($useAi && $answer->feedback_source !== ContentSource::Ai))
            ->keys()->all();
        $aiError = $this->feedback->handle($application, array_values(array_map(strval(...), $pending)), $useAi)['aiError'];

        $saved = $answers();
        if ($saved->isEmpty()) {
            return $aiError;
        }

        $items = array_map(fn (array $question, string $key): array => [
            'category' => $question['category'],
            'question' => $question['question'],
            'answer' => $saved->get($key)?->answer,
            'feedback' => $saved->get($key)?->feedback,
        ], $questions, $keys);

        (new InterviewSession)->forceFill([
            'application_id' => $application->id,
            // Over the answered questions; the count of answered ones is shown next to it.
            'score' => (int) round((float) $saved->avg(fn (InterviewAnswer $answer): int => $answer->feedback['score'] ?? 0)),
            'answered' => $saved->count(),
            'total' => count($questions),
            'content' => $items,
        ])->save();

        return $aiError;
    }
}
