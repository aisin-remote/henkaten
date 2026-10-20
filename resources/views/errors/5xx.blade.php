@include('errors.page', [
    'code' => method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500,
    'title' => 'Layanan sedang mengalami gangguan',
    'message' => 'Permintaan belum dapat diselesaikan. Coba lagi beberapa saat lagi.',
])
