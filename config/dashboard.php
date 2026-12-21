<?php

return [
    // Release the PHP worker between version checks on shared pools.
    'sse_seconds' => env('DASHBOARD_SSE_SECONDS', 0),
];
