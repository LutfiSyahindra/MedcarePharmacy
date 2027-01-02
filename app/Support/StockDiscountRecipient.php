<?php

namespace App\Support;

use App\Models\Menu\Stok\StokBatchModel;

class StockDiscountRecipient
{
    public const LABELS = ['pasien' => 'Pasien', 'apotek' => 'Apotek'];

    public static function forBatch(StokBatchModel $batch): ?string
    {
        if (isset(self::LABELS[$batch->diskon_untuk ?? ''])) {
            return $batch->diskon_untuk;
        }

        $batch->loadMissing('latestPostedReceiptDetail.penerimaanBarang');
        $receipt = $batch->latestPostedReceiptDetail?->penerimaanBarang;

        return $receipt ? ($receipt->diskon_untuk ?: 'pasien') : null;
    }
}
