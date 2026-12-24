<?php

namespace App\Services;

use RuntimeException;

/** Google has not opened Business Profile API access for our project yet (approval pending, quota 0). */
class GoogleAccessPending extends RuntimeException
{
}
