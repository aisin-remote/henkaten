<?php

namespace App\Imports;

use App\Models\HenkatenManagement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithStartRow;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class HenkatenManagementImport implements ToCollection, WithHeadingRow
{
    /**
    * @param array $row
    *
    * @return \Illuminate\Database\Eloquent\Model|null
    */
    protected $origin;

    public function __construct($origin)
    {
        $this->origin = $origin;
    }
    
    public function collection(Collection $rows)
    {
        try {
            DB::beginTransaction();

            foreach ($rows as $row) {
                if (blank($row['table_no']) && blank($row['henkaten_item'])) {
                    continue; // skip empty template rows
                }

                HenkatenManagement::updateOrCreate(
                    [
                        'origin_id' => $this->origin,  // Matching criteria
                        'table_no' => $row['table_no'], // Matching criteria
                        '4M' => strtolower($row['type']), // Matching criteria
                        'henkaten_item' => $row['henkaten_item'], // Matching criteria
                    ],
                    []
                );
            }

            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();

            throw $th;
        }
        
    }
}
