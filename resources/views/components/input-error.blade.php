{{-- Field ke neeche wala error text, poori app mein ek hi pattern:
     har field ke saath id="<field>-error" de kar yeh component lagao
     aur field par @error se aria-invalid + aria-describedby jodo, taake
     screen reader error ko usi field se jod kar sunaye. Yeh sirf
     field ka error dikhata hai, upar wali summary (role="alert") ki
     jagah nahi leta aur validation khud nahi karta. --}}
@props(['messages'])

@if ($messages)
    <ul {{ $attributes->merge(['class' => 'text-sm text-red-600 space-y-1']) }}>
        @foreach ((array) $messages as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
