@props(['field', 'id' => null])

{{--
    A mezőhöz tartozó validációs hibaüzenet - a hozzá tartozó input/select/
    textarea saját maga állítja be az `aria-invalid`/`aria-describedby`
    attribútumait (ott @error(...)-ral, ID-ban erre a komponensre mutatva),
    ezt szándékosan NEM ez a komponens teszi, mert a hívó oldalon (az input
    mellett) sokkal olvashatóbb marad, hogy melyik mezőhöz tartozik.

    Az `id` prop csak akkor kell, ha ugyanaz a validációs mezőnév (`field`,
    pl. "current_password") egy oldalon TÖBBSZÖR is előfordul különböző
    formokban - ilyenkor a `{{ $field }}-error` alapértelmezett ID
    ütközne (duplikált ID egy oldalon), lásd account/edit.blade.php.
--}}
@error($field)
    <div {{ $attributes->merge(['id' => $id ?? $field.'-error', 'class' => 'invalid-feedback', 'role' => 'alert']) }}>{{ $message }}</div>
@enderror
