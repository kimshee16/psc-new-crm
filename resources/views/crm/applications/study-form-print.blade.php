<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title }}</title>
    <style>
        body { max-width: 48rem; margin: 2rem auto; padding: 0 1rem; font: 15px/1.5 system-ui, sans-serif; }
        div { break-inside: avoid; }
        img { display: block; max-width: 300px; max-height: 90px; }
        @media print { button { display: none; } body { margin: 0; padding: 0; } }
    </style>
</head>
<body>
    <button type="button" onclick="window.print()">Print / Save PDF</button>
    <h1>{{ $title }}</h1>
    @foreach($rows as $heading => $fields)
        <h2>{{ $heading }}</h2>
        @foreach($fields as $field)
            <div><strong>{{ $field['label'] }}</strong>
                @if($field['signature'])<img src="{{ $field['value'] }}" alt="Applicant signature">
                @else <span style="white-space: pre-wrap">{{ $field['value'] }}</span>
                @endif
            </div>
        @endforeach
    @endforeach
</body>
</html>
