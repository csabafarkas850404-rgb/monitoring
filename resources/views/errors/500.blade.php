@include('errors.layout', ['code' => 500, 'title' => __('errors.500.title'), 'text' => __('errors.500.text'), 'reload' => in_array(500, [500, 503], true)])
