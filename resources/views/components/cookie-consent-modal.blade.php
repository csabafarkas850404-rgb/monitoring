<div
    class="modal fade"
    id="cookieModal"
    tabindex="-1"
    role="dialog"
    aria-labelledby="cookieModalLabel"
    aria-hidden="true"
    @if ($shouldShowModal)
        data-cookie-consent-should-show
    @endif
>
    <div class="modal-dialog">
        <form id="cookie-consent" class="modal-content px-1" method="POST" data-no-busy data-cookie-consent-saved="{{ collect($groups)->where('accepted', true)->where('disabled', false)->pluck('key')->sort()->implode(',') }}" action="{{ route($routeName) }}">
            <div class="modal-header">
                <span class="cookie-modal__icon" aria-hidden="true"><i class="bi bi-cookie"></i></span>
                <h4 class="modal-title" id="cookieModalLabel">{{ trans('cookie-consent.title') }}</h4>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ trans('cookie-consent.close') }}"></button>
            </div>
            <div class="modal-body">
                <p class="cookie-modal__intro">{{ trans('cookie-consent.description') }}</p>
                @foreach($groups as $group)
                    <div class="cookie-item">
                        <div class="row mb-0">
                            <div class="col-12 col-sm-10 col-md-10 col-lg-10">
                                <label for="{{ $group['input_id'] }}">
                                    @if($group['disabled'])
                                        <i class="bi bi-lock-fill cookie-item__lock" aria-hidden="true"></i>
                                    @endif
                                    {{ $group['title'] }}
                                </label>
                                @if($group['disabled'])
                                    <span id="{{ $group['input_id'] }}-required-hint" class="visually-hidden">{{ trans('cookie-consent.required_hint') }}</span>
                                @endif
                            </div>
                            <div class="col-12 col-sm-2 col-md-2 col-lg-2 switch-container">
                                <div class="form-check form-switch">
                                    <input
                                        class="form-check-input"
                                        type="checkbox"
                                        id="{{ $group['input_id'] }}"
                                        name="allow_cookies[{{ $group['key'] }}]"
                                        @checked($group['checked'])
                                        @disabled($group['disabled'])
                                        @if($group['disabled'])
                                            aria-describedby="{{ $group['input_id'] }}-required-hint"
                                        @endif
                                    >
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-12 description">
                                <div id="{{ $group['collapse_id'] }}" class="collapse description__long mt-2">
                                    <p>{!! $group['description'] !!}</p>
                                    @if($group['table_rows'] !== [])
                                        <div class="table-responsive">
                                            <table class="table">
                                                <caption class="visually-hidden">{{ trans('cookie-consent.table_caption', ['group' => $group['title']]) }}</caption>
                                                <tbody>
                                                    <tr class="success">
                                                        <th class="col-md-2" scope="col">{{ trans('cookie-consent.table_header.name') }}</th>
                                                        <th scope="col">{{ trans('cookie-consent.table_header.domain') }}</th>
                                                        <th scope="col">{{ trans('cookie-consent.table_header.objective') }}</th>
                                                        <th scope="col">{{ trans('cookie-consent.table_header.expiry') }}</th>
                                                    </tr>
                                                    @foreach($group['table_rows'] as $row)
                                                        <tr>
                                                            <td>{{ $row['name'] ?? '' }}</td>
                                                            <td>{{ $row['domain'] ?? '' }}</td>
                                                            <td>{{ $row['objective'] ?? '' }}</td>
                                                            <td>{{ $row['expiry'] ?? '' }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @endif
                                </div>
                                <button
                                    type="button"
                                    class="details-toggle btn btn-link text-primary collapsed p-0 m-0"
                                    aria-expanded="false"
                                    aria-controls="{{ $group['collapse_id'] }}"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#{{ $group['collapse_id'] }}"
                                >
                                    <span class="details-toggle-label details-toggle-label--show">{{ trans('cookie-consent.details_show') }}</span>
                                    <span class="details-toggle-label details-toggle-label--hide">{{ trans('cookie-consent.details_hide') }}</span>
                                    <i class="bi bi-chevron-down details-toggle-chevron" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="modal-footer">
                <div class="alert alert-danger w-100 mb-0 d-none" role="alert" data-cookie-consent-error>{{ trans('cookie-consent.save_failed') }}</div>
                <button type="button" class="btn btn-outline-secondary" data-cookie-consent-action="reject-all">{{ trans('cookie-consent.reject_all') }}</button>
                <button type="button" class="btn btn-outline-primary" data-cookie-consent-action="accept-all">{{ trans('cookie-consent.accept_all') }}</button>
                <button type="submit" class="btn btn-primary text-white">{{ trans('cookie-consent.accept') }}</button>
            </div>
        </form>
    </div>
</div>
