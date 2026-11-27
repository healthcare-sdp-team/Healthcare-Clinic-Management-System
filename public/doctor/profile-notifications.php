<?php

declare(strict_types=1);

http_response_code(410);
header('Content-Type: text/plain; charset=UTF-8');
echo 'Profile correction notifications are no longer available. You can edit your information in My Profile.';
