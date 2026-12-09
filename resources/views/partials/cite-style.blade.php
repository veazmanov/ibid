{{-- APA 7 / Chicago 17 for this collection, remembered per reader. $courseSlug, $style. --}}
<form method="POST" action="{{ route('settings.citation-style') }}" class="bas-cite-style" title="How references are written in {{ $courseName ?? 'this collection' }}">
    @csrf @method('PUT')
    <input type="hidden" name="course" value="{{ $courseSlug }}">
    @foreach (\App\Readings\Reference::STYLES as $key => $label)
        <button type="submit" name="style" value="{{ $key }}" class="{{ $style === $key ? 'is-on' : '' }}" aria-pressed="{{ $style === $key ? 'true' : 'false' }}">{{ $label }}</button>
    @endforeach
</form>
