@extends('template.layouts.page')

@section('page_module', 'transactions/' . $type)

@section('title_postfix', __('Transaction'))

@section('content_container_classes', 'container-fluid')

@section('content_header')
    @switch($action)
        @case('create')
            {{ __('Add new transaction') }}
            @break

        @case('edit')
            {{ __('Edit existing transaction') }}
            @break

        @case('clone')
            {{ __('Clone existing transaction') }}
            @break

        @case('enter')
            {{ __('Enter scheduled transaction instance') }}
            @break

        @case('replace')
            {{ __('Clone scheduled transaction and close base item') }}
            @break

        @case('finalize')
            {{ __('Finalize draft transaction') }}
            @break

        @case('template')
            {{ ($template['id'] ?? null) ? __('Edit transaction template') : __('New transaction template') }}
            @break
    @endswitch
@endsection

@section('content')
    {{-- display the form based on the type of the transaction --}}
    @if ($type === 'standard')
        <div id="app" class="transaction-form-page">
            {{-- Decided here and with its height reserved, so that the form does not jump when the card loads --}}
            @if ($action === 'create' && ! auth()->user()->hasFlag('dismissOnboardingWidgetTransactionStandard'))
                <onboarding-card
                    class="mb-3 transaction-form-onboarding"
                    card-title="{{ __('Guided tour') }}"
                    completed-message="{{ __('You can dismiss this widget to hide it forever.') }}"
                    topic="TransactionStandard"
                    ignore-dismissal
                    :usual-height="148"
                ></onboarding-card>
            @endif
            <transaction-container-standard
                action = "{{ $action }}"
                @if ($transaction)
                    :transaction = "{{ $transaction }}"
                @endif
                @isset($ai_document_id)
                    :ai-document-id = "{{ $ai_document_id }}"
                @endisset
                @isset($template)
                    :template-info = "{{ json_encode($template) }}"
                @endisset
                @if (! empty($transaction_template_id))
                    :transaction-template-id = "{{ $transaction_template_id }}"
                @endif
            ></transaction-container-standard>
        </div>
    @elseif ($type === 'investment')
        <div id="app" class="transaction-form-page">
            {{-- Decided here and with its height reserved, so that the form does not jump when the card loads --}}
            @if ($action === 'create' && ! auth()->user()->hasFlag('dismissOnboardingWidgetTransactionInvestment'))
                <onboarding-card
                    class="mb-3 transaction-form-onboarding"
                    card-title="{{ __('Guided tour') }}"
                    completed-message="{{ __('You can dismiss this widget to hide it forever.') }}"
                    topic="TransactionInvestment"
                    ignore-dismissal
                    :usual-height="148"
                ></onboarding-card>
            @endif
            <transaction-container-investment
                action = "{{ $action }}"
                @if($transaction)
                    :transaction = "{{ $transaction }}"
                @endif
                @isset($ai_document_id)
                    :ai-document-id = "{{ $ai_document_id }}"
                @endisset
                @isset($template)
                    :template-info = "{{ json_encode($template) }}"
                @endisset
                @if (! empty($transaction_template_id))
                    :transaction-template-id = "{{ $transaction_template_id }}"
                @endif
            ></transaction-container-investment>
        </div>
    @endif
@endsection
