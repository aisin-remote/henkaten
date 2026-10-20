@include('errors.page', [
    'code' => method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 400,
    'title' => 'Permintaan tidak dapat diproses',
    'message' => 'Alamat atau permintaan ini tidak valid. Periksa kembali, atau kembali ke aplikasi.',
])
