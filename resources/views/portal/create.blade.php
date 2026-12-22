<x-layout :title="'New request · '.$site->name">
    <div class="narrow">
        <a class="back-link" href="{{ route('portal.index', $site->slug) }}">← Your requests</a>
        <h1>New request</h1>
        <p>{{ $site->name }}</p>

        @if ($departments->isEmpty())
            <div class="panel empty-state">
                <h2>Requests are paused</h2>
                <p>There are no departments accepting requests right now.</p>
            </div>
        @else
            <div class="panel auth-panel">
                <form action="{{ route('portal.store', $site->slug) }}" method="post" enctype="multipart/form-data" class="form">
                    @csrf
                    <input type="hidden" name="request_key" value="{{ $requestKey }}">
                    <x-field label="Subject" name="subject" required maxlength="160" />
                    <div class="field">
                        <label for="department_id">Department</label>
                        <select id="department_id" name="department_id" required
                            @error('department_id') aria-invalid="true" aria-describedby="department-error" @enderror>
                            <option value="">Choose a department</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}" @selected(old('department_id') == $department->id)>{{ $department->name }}</option>
                            @endforeach
                        </select>
                        @error('department_id')
                            <p class="field-error" id="department-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="field">
                        <label for="body">How can we help?</label>
                        <textarea id="body" name="body" rows="7" maxlength="10000" required
                            @error('body') aria-invalid="true" aria-describedby="body-error" @enderror>{{ old('body') }}</textarea>
                        @error('body')
                            <p class="field-error" id="body-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <x-attachments-input id="opening-files" :uploads="$uploads" />
                    <button type="submit" class="button">Send request</button>
                </form>
            </div>
        @endif
    </div>
</x-layout>
