<?php

namespace App\Http\Requests\Watch;

class CommentWatchItemRequest extends WatchActionRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'comment' => ['required', 'string', 'max:2000']];
    }

    public function messages(): array
    {
        return ['comment.required' => 'Escreva o comentário.'];
    }
}
