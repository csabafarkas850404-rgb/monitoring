@include('errors.layout', ['code' => 503, 'title' => __('errors.503.title'), 'text' => __('errors.503.text'), 'reload' => in_array(503, [500, 503], true)])
