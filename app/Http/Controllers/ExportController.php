<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Kunjungan;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    /**
     * Export active filtered Kunjungan list to Excel (.xlsx).
     */
    public function exportKunjungan(Request $request): Response
    {
        $query = Kunjungan::with([
            'jenisLayanan:id,nama',
            'potensiPending:id,nama',
            'subKategori:id,nama',
            'statusKendala:id,nama',
            'statusKlaim:id,nama',
            'pic:id,name',
            'kelompokTagihan',
        ])->filter($request);

        $maxRows = config('sigapp.export_max_rows', 20000);
        $count = (clone $query)->count();

        if ($count > $maxRows) {
            return response()->json([
                'message' => 'Jumlah baris melebihi batas export. Persempit filter.',
            ], 422);
        }

        // Log export in audit log
        AuditLog::create([
            'user_id' => $request->user()?->id,
            'entitas' => 'kunjungan',
            'entitas_id' => 0,
            'aksi' => 'export',
            'nilai_lama' => null,
            'nilai_baru' => [
                'filter' => $request->all(),
                'jumlah_baris' => $count,
            ],
        ]);

        $visits = $query->orderBy('tgl_registrasi', 'desc')->get();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        // Header row
        $headers = [
            'No',
            'ID SIMRS',
            'No. RM',
            'Nama Pasien',
            'Tanggal Pelayanan',
            'Jenis Layanan',
            'No. SEP',
            'Jenis SEP',
            'Potensi Pending',
            'Sub-kategori',
            'Kendala',
            'Tindak Lanjut',
            'PIC',
            'Status Kendala',
            'Status Klaim',
            'Kelompok Tagihan',
            'Tarif',
        ];

        $sheet->fromArray($headers, null, 'A1');

        // Style headers bold
        $sheet->getStyle('A1:Q1')->getFont()->setBold(true);

        $rowIdx = 2;
        foreach ($visits as $index => $v) {
            $sheet->setCellValueExplicit("A{$rowIdx}", (string) ($index + 1), DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("B{$rowIdx}", (string) $v->id_kunjungan_simrs, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$rowIdx}", (string) $v->no_rm, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$rowIdx}", (string) $v->nama_pasien, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("E{$rowIdx}", (string) ($v->tgl_registrasi ? $v->tgl_registrasi->format('Y-m-d H:i') : ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("F{$rowIdx}", (string) ($v->jenisLayanan ? $v->jenisLayanan->nama : ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("G{$rowIdx}", (string) ($v->no_sep ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("H{$rowIdx}", (string) ($v->sep_efektif ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("I{$rowIdx}", (string) ($v->potensiPending ? $v->potensiPending->nama : ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("J{$rowIdx}", (string) ($v->subKategori ? $v->subKategori->nama : ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("K{$rowIdx}", (string) ($v->kendala ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("L{$rowIdx}", (string) ($v->tindak_lanjut ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("M{$rowIdx}", (string) ($v->pic ? $v->pic->name : ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("N{$rowIdx}", (string) ($v->statusKendala ? $v->statusKendala->nama : ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("O{$rowIdx}", (string) ($v->statusKlaim ? $v->statusKlaim->nama : ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("P{$rowIdx}", (string) ($v->kelompok_id ? "Kelompok #{$v->kelompok_id} ({$v->peran_gabung})" : '-'), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("Q{$rowIdx}", (string) ($v->tarif !== null ? (string) (float) $v->tarif : ''), DataType::TYPE_STRING);
            $rowIdx++;
        }

        $fileName = 'SIGAPP_Export_'.now()->format('Y-m-d_His').'.xlsx';

        $response = new StreamedResponse(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        });

        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="'.$fileName.'"');
        $response->headers->set('Cache-Control', 'max-age=0');

        return $response;
    }
}
