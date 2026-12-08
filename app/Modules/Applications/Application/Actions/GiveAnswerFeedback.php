<?php

declare(strict_types=1);

namespace App\Modules\Applications\Application\Actions;

use App\Modules\Applications\Application\Generators\AnswerFeedbackWriter;
use App\Modules\Applications\Application\ResumeBuilder;
use App\Modules\Applications\Infrastructure\Models\Application;
use App\Modules\Applications\Infrastructure\Models\InterviewAnswer;
use App\Modules\Identity\Application\Actions\GrantConsent;
use App\Modules\Identity\Domain\Enums\ConsentPurpose;

/** Grades practised answers, with plain checks or, if the person asks, with AI. */
final readonly class GiveAnswerFeedback
{
    public function __construct(private AnswerFeedbackWriter $writer, private ResumeBuilder $resumes, private GrantConsent $grantConsent) {}

    /**
     * @param  list<string>  $keys
     * @return array{graded: int, aiError: string|null} keys without a question or an answer are ignored
     */
    public function handle(Application $application, array $keys, bool $useAi): array
    {
        $application->loadMissing('user', 'interviewPrep');
        $user = $application->user;
        $answers = [];
        $items = [];
        foreach (InterviewAnswer::query()->where('application_id', $application->id)->whereIn('question_key', $keys)->get() as $answer) {
            $question = SaveInterviewAnswer::questionFor($application, $answer->question_key);
            if ($question !== null) {
                $answers[] = $answer;
                $items[] = [...$question, 'answer' => $answer->answer];
            }
        }

        if ($user === null || $answers === []) {
            return ['graded' => 0, 'aiError' => null];
        }

        if ($useAi) {
            // The checkbox is the explicit consent to send the answers to an AI provider.
            $this->grantConsent->handle($user, ConsentPurpose::AiProcessing);
        }

        $language = $application->interviewPrep->language ?? app()->getLocale();
        $written = $this->writer->write($user, $items, $this->resumes->for($user, $language), $language, $useAi);

        foreach ($answers as $index => $answer) {
            $answer->fill(['feedback' => $written['results'][$index]['feedback'], 'feedback_source' => $written['results'][$index]['source']])->save();
        }

        return ['graded' => count($answers), 'aiError' => $written['aiError']];
    }
}
