@component('mail::message')

{{ __('mail.common.greeting', ['name' => $document->user->name]) }}

{{ __('mail.ai_document_dismissed_non_financial.intro') }}

@include('emails.partials.ai-document-details')

{{ __('mail.ai_document_dismissed_non_financial.next_action_text') }}

@component('mail::button', ['url' => route('ai-documents.show', $document->id)])
{{ __('mail.ai_document_dismissed_non_financial.button_open_document') }}
@endcomponent

{{ __('mail.common.thanks') }}<br>
{{ config('app.name') }}

@endcomponent
