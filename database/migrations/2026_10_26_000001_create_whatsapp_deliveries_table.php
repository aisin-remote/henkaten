<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        $connection = Schema::getConnection();
        $mysql = $connection->getDriverName() === 'mysql';
        $parent = null;
        if ($mysql) {
            $parent = $connection->selectOne(
                'SELECT c.CHARACTER_SET_NAME AS charset, c.COLLATION_NAME AS collation, t.ENGINE AS engine
                 FROM information_schema.COLUMNS c
                 JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
                 WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = ? AND c.COLUMN_NAME = ?',
                [$connection->getTablePrefix().'henkatens', 'id']
            );
            if (!$parent || strcasecmp($parent->engine, 'InnoDB') !== 0
                || !preg_match('/^[a-zA-Z0-9_]+$/', (string) $parent->charset)
                || !preg_match('/^[a-zA-Z0-9_]+$/', (string) $parent->collation)) {
                throw new RuntimeException('Foreign key WhatsApp memerlukan henkatens.id berupa UUID teks dengan engine InnoDB. Tabel henkatens tidak diubah.');
            }
        }

        // MySQL dapat meninggalkan tabel setelah CREATE berhasil tetapi ALTER FK gagal.
        if (!Schema::hasTable('whatsapp_deliveries')) {
            Schema::create('whatsapp_deliveries', function (Blueprint $table) use ($parent, $mysql) {
                $table->uuid('id')->primary();
                $foreignId = $table->string('henkaten_id', 191);
                if ($mysql) {
                    $table->engine = 'InnoDB';
                    $foreignId->charset($parent->charset)->collation($parent->collation);
                } else {
                    $table->foreign('henkaten_id')->references('id')->on('henkatens')->cascadeOnDelete();
                }
                $table->string('kind', 24);
                $table->string('status', 24)->default('queued');
                $table->string('phone');
                $table->longText('message');
                $table->unsignedInteger('attempts')->default(0);
                $table->timestamp('last_attempt_at')->nullable();
                $table->timestamp('accepted_at')->nullable();
                $table->timestamp('failed_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();
                // Index satu kolom tetap muat di server lama dengan batas key 767 byte.
                $table->index('henkaten_id');
            });
        }

        if ($mysql && !$connection->selectOne(
            'SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
             AND REFERENCED_TABLE_NAME = ? AND REFERENCED_COLUMN_NAME = ?',
            [$connection->getTablePrefix().'whatsapp_deliveries', 'henkaten_id', $connection->getTablePrefix().'henkatens', 'id']
        )) {
            $tableName = $connection->getQueryGrammar()->wrapTable('whatsapp_deliveries');
            $child = $connection->selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$connection->getTablePrefix().'whatsapp_deliveries']);
            if (strcasecmp($child->engine, 'InnoDB') !== 0) {
                $connection->statement("ALTER TABLE {$tableName} ENGINE = InnoDB");
            }
            // Hanya kolom referensi tabel baru yang disesuaikan; data dan tabel lama tetap.
            $connection->statement("ALTER TABLE {$tableName} MODIFY `henkaten_id` VARCHAR(191) CHARACTER SET {$parent->charset} COLLATE {$parent->collation} NOT NULL");
            Schema::table('whatsapp_deliveries', function (Blueprint $table) {
                $table->foreign('henkaten_id')->references('id')->on('henkatens')->cascadeOnDelete();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('whatsapp_deliveries');
    }
};
