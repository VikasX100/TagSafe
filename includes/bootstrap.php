<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/rate_limit.php';

securityStartSession();
securityApplyHeaders();
securityInitSessionMeta();
