<?php

// Behind Vercel the visitor's address and https arrive in headers. Only trust them where a proxy really sets them.
return ['proxies' => env('TRUSTED_PROXIES')];
