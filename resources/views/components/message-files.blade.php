@props(['files'])
@foreach ($files->where('scan_state', 'clean') as $file)
    <p><a href="{{ route('files.download', $file->id) }}">{{ $file->display_name }}</a></p>
@endforeach
