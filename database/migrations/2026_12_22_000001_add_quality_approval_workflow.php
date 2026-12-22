<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = Schema::getConnection();
        $mysql = $connection->getDriverName() === 'mysql';
        $parent = null;

        if ($mysql) {
            $parent = $connection->selectOne(
                'SELECT c.COLUMN_TYPE AS column_type, c.CHARACTER_SET_NAME AS charset, c.COLLATION_NAME AS collation, t.ENGINE AS engine
                 FROM information_schema.COLUMNS c
                 JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
                 WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = ? AND c.COLUMN_NAME = ?',
                [$connection->getTablePrefix().'henkatens', 'id']
            );
            if (! $parent || strcasecmp($parent->engine, 'InnoDB') !== 0
                || ! preg_match('/^[a-zA-Z0-9_]+$/', (string) $parent->charset)
                || ! preg_match('/^[a-zA-Z0-9_]+$/', (string) $parent->collation)) {
                throw new RuntimeException('Migration Quality Approval memerlukan henkatens.id berupa UUID InnoDB.');
            }
        }

        // 1. Tabel khusus Quality Inspection & Approval (terpisah dari troubleshoots Produksi)
        if (! Schema::hasTable('henkaten_quality_inspections')) {
            Schema::create('henkaten_quality_inspections', function (Blueprint $table) use ($mysql, $parent) {
                $table->uuid('id')->primary();
                $foreignId = $table->char('henkaten_id', 36);
                if ($mysql) {
                    $table->engine = 'InnoDB';
                    $foreignId->charset($parent->charset)->collation($parent->collation);
                } else {
                    $table->foreign('henkaten_id')->references('id')->on('henkatens')->cascadeOnDelete();
                }

                $table->enum('inspection_report', ['need', 'no need']);
                $table->string('part', 255)->nullable();
                $table->enum('before_treatment', ['ok', 'ng']);
                $table->enum('after_treatment', ['ok', 'ng']);
                $table->string('pic_quality', 255);

                $table->enum('status', ['pending', 'approved', 'ng_hold'])->default('pending');
                $table->enum('judgement_scope', ['plant_only', 'cross_plant'])->default('plant_only');

                $table->string('inspected_by', 255)->nullable();
                $table->string('inspected_by_user_id', 191)->nullable();
                $table->dateTime('inspected_at')->nullable();

                $table->string('approved_by', 255)->nullable();
                $table->string('approved_by_user_id', 191)->nullable();
                $table->dateTime('approved_at')->nullable();

                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique('henkaten_id', 'hqi_henkaten_unique');
                $table->index(['status', 'judgement_scope'], 'hqi_status_scope_index');
            });
        }

        // Pastikan tipe/charset henkaten_id identik dengan henkatens.id sebelum pasang FK di MariaDB 5.5
        if ($mysql && ! $connection->selectOne(
            'SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
             AND REFERENCED_TABLE_NAME = ? AND REFERENCED_COLUMN_NAME = ?',
            [$connection->getTablePrefix().'henkaten_quality_inspections', 'henkaten_id', $connection->getTablePrefix().'henkatens', 'id']
        )) {
            $tableName = $connection->getQueryGrammar()->wrapTable('henkaten_quality_inspections');
            $connection->statement(
                "ALTER TABLE {$tableName} MODIFY `henkaten_id` {$parent->column_type} CHARACTER SET {$parent->charset} COLLATE {$parent->collation} NOT NULL"
            );
            Schema::table('henkaten_quality_inspections', function (Blueprint $table) {
                $table->foreign('henkaten_id', 'hqi_henkaten_id_fk')
                    ->references('id')->on('henkatens')->cascadeOnDelete();
            });
        }

        // 2. Buat kolom Quality di troubleshoots menjadi nullable agar submit Produksi tidak wajib mengisi Quality
        if ($mysql) {
            $tsTable = $connection->getQueryGrammar()->wrapTable('troubleshoots');
            foreach ([
                'inspection_report' => "ENUM('need','no need')",
                'before_treatment' => "ENUM('ok','ng')",
                'after_treatment' => "ENUM('ok','ng')",
            ] as $column => $enumType) {
                $meta = $connection->selectOne(
                    'SELECT IS_NULLABLE AS nullable, CHARACTER_SET_NAME AS charset, COLLATION_NAME AS collation
                     FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                    [$connection->getTablePrefix().'troubleshoots', $column]
                );
                if ($meta && strtoupper((string) $meta->nullable) !== 'YES') {
                    $charsetClause = ($meta->charset && $meta->collation)
                        ? " CHARACTER SET {$meta->charset} COLLATE {$meta->collation}"
                        : '';
                    $connection->statement("ALTER TABLE {$tsTable} MODIFY `{$column}` {$enumType}{$charsetClause} NULL DEFAULT NULL");
                }
            }
        }

        // 3. Perluas tabel approvals untuk JP (approver utama), LDR/SPV/MGR (Mengetahui), bypass Quality & flag legacy
        Schema::table('approvals', function (Blueprint $table) {
            if (! Schema::hasColumn('approvals', 'jp')) {
                $table->string('jp', 255)->nullable();
            }
            if (! Schema::hasColumn('approvals', 'jp_approved_at')) {
                $table->dateTime('jp_approved_at')->nullable();
            }
            if (! Schema::hasColumn('approvals', 'approved_without_quality')) {
                $table->boolean('approved_without_quality')->default(false);
            }
            if (! Schema::hasColumn('approvals', 'is_legacy')) {
                $table->boolean('is_legacy')->default(false);
            }
            if (! Schema::hasColumn('approvals', 'ldr_ack_at')) {
                $table->dateTime('ldr_ack_at')->nullable();
            }
            if (! Schema::hasColumn('approvals', 'spv_ack_at')) {
                $table->dateTime('spv_ack_at')->nullable();
            }
            if (! Schema::hasColumn('approvals', 'mgr_ack_at')) {
                $table->dateTime('mgr_ack_at')->nullable();
            }
        });

        // Tandai seluruh baris approval lama sebagai legacy agar 5.534 kasus historis tidak membanjiri antrean Quality
        DB::table('approvals')->where('is_legacy', false)->update(['is_legacy' => true]);
    }

    public function down(): void
    {
        Schema::table('approvals', function (Blueprint $table) {
            $drop = array_values(array_filter([
                'jp',
                'jp_approved_at',
                'approved_without_quality',
                'is_legacy',
                'ldr_ack_at',
                'spv_ack_at',
                'mgr_ack_at',
            ], fn ($col) => Schema::hasColumn('approvals', $col)));

            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });

        Schema::dropIfExists('henkaten_quality_inspections');
    }
};
