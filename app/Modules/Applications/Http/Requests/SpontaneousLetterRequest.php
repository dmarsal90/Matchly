<?php

declare(strict_types=1);

namespace App\Modules\Applications\Http\Requests;

use App\Modules\Identity\Domain\Enums\ConsentPurpose;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SpontaneousLetterRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'company' => ['required', 'string', 'max:255'],
            'use_ai' => ['boolean'],
            'ai_consent' => ['exclude_unless:use_ai,true,1', Rule::excludeIf(fn (): bool => (bool) $this->user()?->hasConsented(ConsentPurpose::AiProcessing)), 'accepted'],
        ];
    }

    public function company(): string
    {
        return $this->string('company')->toString();
    }
}
