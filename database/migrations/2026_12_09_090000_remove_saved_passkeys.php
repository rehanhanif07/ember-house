<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Passkeys are switched off, so saved ones can't be used. They're removed rather than left
 * lying around. Everyone signs in with their email and password.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('passkeys')->delete();
    }

    public function down(): void
    {
        // Deleted passkeys can't come back; people add them again if passkeys are switched on.
    }
};
