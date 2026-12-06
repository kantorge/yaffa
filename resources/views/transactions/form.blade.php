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
            {{ __('Modify existing transaction') }}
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
            {{ ($template['id'] ?? null) ? __('Modify transaction template') : __('New transaction template') }}
            @break
    @endswitch
@endsection

@section('content')
    {{-- display the form based on the type of the transaction --}}
    @if ($type === 'standard')
        <div id="app">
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
        <div id="app">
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
