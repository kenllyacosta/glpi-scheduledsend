<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

/** Internal marker raised only while acquiring the ticket row lock, before any publication call. */
final class TransientLockFailure extends \RuntimeException
{
}
