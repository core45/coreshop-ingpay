@extends('layouts.front')

@section('content')
    <section class="max-w-screen-md mx-auto w-full px-4 py-12">
        <h1 class="text-2xl font-medium">{{ __('ingpay::messages.select.heading') }}</h1>
        <p class="mt-2 opacity-80">{{ __('ingpay::messages.select.subheading') }}</p>

        @if ($errors->any())
            <div class="mt-4 p-3 rounded border border-red-300 bg-red-50 text-red-800">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('ingpay.select.submit', ['order' => $order->uuid]) }}" class="mt-6 space-y-4">
            @csrf

            <div class="space-y-2">
                @foreach ($methods as $method)
                    <label class="flex items-center gap-3 p-3 border rounded cursor-pointer">
                        <input
                            type="radio"
                            name="method"
                            value="{{ $method->value }}"
                            @checked($selected === $method)
                            required
                        >
                        <span>{{ $method->label() }}</span>
                    </label>
                @endforeach
            </div>

            {{-- Second step: BLIK needs the 6-digit code before the transaction is created. --}}
            @if ($needsBlikCode)
                <div>
                    <label for="blik_code" class="block font-medium">{{ __('ingpay::messages.select.blik_code') }}</label>
                    <input
                        id="blik_code"
                        type="text"
                        name="blik_code"
                        inputmode="numeric"
                        pattern="[0-9]{6}"
                        maxlength="6"
                        autocomplete="one-time-code"
                        class="mt-1 w-40 border rounded px-3 py-2 tracking-widest"
                        required
                    >
                    <p class="mt-1 text-sm opacity-70">{{ __('ingpay::messages.select.blik_code_help') }}</p>
                </div>
            @endif

            <button type="submit" class="px-5 py-2 rounded bg-buynow font-medium">
                {{ __('ingpay::messages.select.continue') }}
            </button>
        </form>
    </section>
@endsection
