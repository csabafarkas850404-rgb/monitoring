{{-- Az egységes oldalfejléc (x-page-header) régi, include-os formája: $title kötelező, $description opcionális. --}}
<x-page-header :title="$title" :description="$description ?? null" />
