{{-- A GYIK oldal kategória-harmonikája (resources/views/faq/index.blade.php).
     A data-faq-* attribútumokra a kereső (resources/js/faq.js) épít; a
     "faq-" előtagú id-k a kategória-navigáció horgonyai (#faq-login stb.). --}}
<div class="{{$sectionClasses}}">
    <div class="accordion">
        @foreach($data as $group => $groupData)
            <div class="accordion-item" data-faq-category="{{ $group }}">
                <h2 class="accordion-header" id="faq-{{ $group }}-heading">
                    <button class="accordion-button fw-bold collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq-{{ $group }}" aria-expanded="false" aria-controls="faq-{{ $group }}">
                        {{$groupData['title']}}
                    </button>
                </h2>
                <div id="faq-{{ $group }}" class="accordion-collapse collapse" aria-labelledby="faq-{{ $group }}-heading" data-bs-parent="#faq-data">
                    <div class="accordion-body">
                        @foreach($groupData['items'] as $key => $row)
                            <div class="row mb-3" data-faq-item>
                                <div class="col-12 col-md-3 fw-bold">{!! $row['question'] !!}</div>
                                <div class="col-12 col-md-9">{!! $row['answer'] !!}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
