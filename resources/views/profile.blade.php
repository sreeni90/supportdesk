<x-layout title="Profile">
    <section class="narrow">
        <h1>Profile</h1>
        @if (session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
        <form class="form panel auth-panel" method="post" action="{{ route('profile.update') }}">
            @csrf
            @method('PATCH')
            <x-field label="Name" name="name" :value="$user->name" required maxlength="255" autocomplete="name" />
            <div class="field">
                <label for="timezone">Timezone</label>
                <select id="timezone" name="timezone">
                    @foreach (DateTimeZone::listIdentifiers() as $timezone)
                        <option @selected(old('timezone', $user->timezone) === $timezone)>{{ $timezone }}</option>
                    @endforeach
                </select>
            </div>
            <button class="button">Save profile</button>
        </form>
    </section>
</x-layout>
