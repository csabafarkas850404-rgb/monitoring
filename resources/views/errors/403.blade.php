@include('errors.layout', ['code' => 403, 'title' => __('errors.403.title'), 'text' => __('errors.403.text'), 'reload' => in_array(403, [500, 503], true)])
