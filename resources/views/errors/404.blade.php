@include('errors.layout', ['code' => 404, 'title' => __('errors.404.title'), 'text' => __('errors.404.text'), 'reload' => in_array(404, [500, 503], true)])
