<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 13.5: Listing Loop goes through its own connector (off-market and pre-market only, once
 * the provider agreement is signed) and Juwai through its own (Juwai XML in US dollars by FTP).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('portals')->where('key', 'listingloop')->update(['name' => 'Listing Loop (off-market and pre-market)', 'method' => 'api', 'connector' => 'listingloop', 'updated_at' => now()]);
        DB::table('portals')->where('key', 'juwai')->update(['name' => 'Juwai (buyers in China)', 'connector' => 'juwai', 'directory_status' => 'ready', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('portals')->where('key', 'listingloop')->update(['name' => 'Listing Loop (Aussie)', 'method' => 'reaxml', 'connector' => null]);
        DB::table('portals')->where('key', 'juwai')->update(['name' => 'Juwai', 'connector' => null, 'directory_status' => 'available']);
    }
};
