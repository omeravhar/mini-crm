<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $namesBySlug = [
            'new' => 'חדש',
            'contacted' => 'נוצר קשר',
            'qualified' => 'מאושר',
            'proposal' => 'הצעה',
            'won' => 'נסגר בהצלחה',
            'lost' => 'לא רלוונטי',
        ];

        foreach ($namesBySlug as $slug => $name) {
            DB::table('lead_statuses')
                ->where('slug', $slug)
                ->update(['name' => $name]);
        }
    }

    public function down(): void
    {
        // Irreversible data fix.
    }
};
