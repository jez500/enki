<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moves the activity_log table to the spatie/laravel-activitylog v5 schema.
 *
 * v5 stores tracked model changes in `attribute_changes` instead of `properties`,
 * and it no longer uses `batch_uuid`.
 */
return new class extends Migration
{
    private const array CHANGE_KEYS = ['attributes', 'old'];

    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->json('attribute_changes')->nullable()->after('causer_id');
        });

        Schema::table('activity_log', function (Blueprint $table): void {
            $table->dropColumn('batch_uuid');
        });

        DB::table('activity_log')
            ->whereNotNull('properties')
            ->eachById(function (object $row): void {
                $properties = json_decode((string) $row->properties, true);

                if (! is_array($properties)) {
                    return;
                }

                $changes = array_intersect_key($properties, array_flip(self::CHANGE_KEYS));

                if ($changes === []) {
                    return;
                }

                $remaining = array_diff_key($properties, array_flip(self::CHANGE_KEYS));

                DB::table('activity_log')->where('id', $row->id)->update([
                    'attribute_changes' => json_encode($changes),
                    'properties' => $remaining === [] ? null : json_encode($remaining),
                ]);
            });
    }

    public function down(): void
    {
        DB::table('activity_log')
            ->whereNotNull('attribute_changes')
            ->eachById(function (object $row): void {
                $properties = json_decode((string) ($row->properties ?? '[]'), true) ?: [];
                $changes = json_decode((string) $row->attribute_changes, true) ?: [];

                DB::table('activity_log')->where('id', $row->id)->update([
                    'properties' => json_encode(array_merge($properties, $changes)),
                ]);
            });

        Schema::table('activity_log', function (Blueprint $table): void {
            $table->uuid('batch_uuid')->nullable()->after('properties');
        });

        Schema::table('activity_log', function (Blueprint $table): void {
            $table->dropColumn('attribute_changes');
        });
    }
};
