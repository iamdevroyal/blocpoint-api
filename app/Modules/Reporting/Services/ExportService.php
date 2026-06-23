<?php

namespace App\Modules\Reporting\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ExportService
{
    /**
     * Generate a CSV file from raw associative array data.
     *
     * @param iterable $data Collection or array of data rows
     * @param array $headers The headers for the CSV
     * @param string $prefix Prefix for the filename
     * @return string The relative path to the stored file
     */
    public function generateCSV($data, array $headers, string $prefix = 'export'): string
    {
        $filename = 'reports/' . $prefix . '_' . now()->format('YmdHis') . '_' . Str::random(6) . '.csv';
        
        // Ensure the directory exists
        if (!Storage::disk('local')->exists('reports')) {
            Storage::disk('local')->makeDirectory('reports');
        }

        $filePath = Storage::disk('local')->path($filename);
        
        $handle = fopen($filePath, 'w');
        
        // Write headers
        fputcsv($handle, $headers);
        
        // Write data lines
        foreach ($data as $row) {
            // Convert objects to arrays if necessary
            $rowArray = (array) $row;
            fputcsv($handle, $rowArray);
        }
        
        fclose($handle);

        return $filename; // Returns path relative to configured disk
    }
}
