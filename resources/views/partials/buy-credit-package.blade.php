<form method="POST" action="{{ route('credits.buy') }}" @if($autoSubmit ?? false) id="resume-credit-purchase" @endif>
    @csrf
    <input type="hidden" name="package_id" value="{{ $package->id }}">
    <button type="submit" class="sh-btn sh-btn--primary sh-btn--full">
        {{ __('ui.credits.buy_package', ['name' => $package->displayName()]) }}
    </button>
</form>
