<?php

namespace App\Accounts;

use RuntimeException;

/** Taking an operation back now would leave the accounts in a state they never were in. */
final class UndoRefused extends RuntimeException {}
