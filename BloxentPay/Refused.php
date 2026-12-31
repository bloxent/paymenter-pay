<?php

namespace Paymenter\Extensions\Gateways\BloxentPay;

use RuntimeException;

/** Something did not go through, said in words for the owner. The customer never sees them. */
class Refused extends RuntimeException {}
