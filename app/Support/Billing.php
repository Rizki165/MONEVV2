<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tagihan angsuran berikutnya untuk setiap pinjaman yang belum lunas.
 */
class Billing
{
    /**
     * days_left negatif berarti terlambat. Angsuran terakhir bisa lebih kecil karena pokoknya tinggal sisa pinjaman.
     *
     * @return Collection<int, object> posisi pinjaman ditambah due_date, days_left, dan installment
     */
    public static function due(Carbon $date, ?string $ktp = null): Collection
    {
        return LoanPortfolio::positions($date, $ktp)
            ->filter(fn (object $loan) => $loan->balance > 0)
            ->each(function (object $loan) use ($date) {
                $loan->due_date = Carbon::parse($loan->TglPinjam)->startOfDay()->addMonthsNoOverflow((int) $loan->paid_count + 1);
                $loan->days_left = (int) $date->copy()->startOfDay()->diffInDays($loan->due_date);
                $loan->installment = min($loan->JmlAngsur, $loan->balance) + $loan->JmlBunga;
            })
            ->sortBy('due_date')
            ->values();
    }

    /**
     * Tanggal angsuran terakhir kalau sudah lebih dari seminggu, tanda pembayaran belum dicatat semua.
     */
    public static function staleSince(): ?Carbon
    {
        $lastPayment = DB::table('tangsur')->max('TglBayar');

        return $lastPayment && Carbon::parse($lastPayment)->lt(today()->subWeek()) ? Carbon::parse($lastPayment) : null;
    }

    /**
     * Tautan WhatsApp berisi pengingat yang masih bisa diubah sebelum dikirim.
     */
    public static function reminderUrl(object $loan): ?string
    {
        $phone = Format::whatsapp($loan->Telp);

        if ($phone === null) {
            return null;
        }

        $status = $loan->days_left < 0 ? 'sudah jatuh tempo pada' : 'akan jatuh tempo pada';
        $message = "Yth. Bapak/Ibu {$loan->NmPeminjam}, kami dari KSP Sejahtera Abadi mengingatkan angsuran pinjaman No. {$loan->NoPinjam}"
            .' sebesar Rp '.Format::money($loan->installment)." per bulan {$status} ".$loan->due_date->format('d/m/Y')
            .'. Abaikan pesan ini kalau sudah membayar. Terima kasih.';

        return "https://wa.me/{$phone}?text=".rawurlencode($message);
    }
}
