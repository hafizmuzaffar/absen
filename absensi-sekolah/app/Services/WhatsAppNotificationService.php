<?php

namespace App\Services;

use App\Models\GateAttendance;
use App\Models\NotificationLog;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppNotificationService
{
    /**
     * Kirim notifikasi WhatsApp ke semua wali murid tertaut saat murid absen masuk gerbang.
     *
     * @return array<int, NotificationLog>
     */
    public function sendGateCheckIn(Student $student, GateAttendance $attendance): array
    {
        $student->loadMissing(['schoolClass', 'parents']);

        $logs = [];
        foreach ($student->parents as $parent) {
            if (empty($parent->phone)) {
                continue;
            }

            $message = $this->buildGateCheckInMessage($parent, $student, $attendance);
            $logs[] = $this->sendToUser($parent, 'gate_check_in', $message);
        }

        return $logs;
    }

    public function buildGateCheckInMessage(User $parent, Student $student, GateAttendance $attendance): string
    {
        $scanTime = Carbon::parse($attendance->scan_time)->timezone('Asia/Jakarta');
        $className = $student->schoolClass?->name ?? '-';
        $statusLabel = $attendance->status === 'TERLAMBAT' ? 'TERLAMBAT' : 'HADIR (Tepat Waktu)';

        return implode("\n", [
            '*[Absensi Sekolah]*',
            "Yth. {$parent->name},",
            "Ananda *{$student->name}* (NIS: {$student->nis} | Kelas: {$className}) telah melakukan absensi masuk gerbang sekolah.",
            '',
            "Status  : *{$statusLabel}*",
            "Tanggal : {$attendance->date}",
            "Waktu   : {$scanTime->format('H:i:s')} WIB",
            "Metode  : {$attendance->method}",
        ]);
    }

    public function sendToUser(User $recipient, string $templateKey, string $message): NotificationLog
    {
        $log = NotificationLog::create([
            'recipient_id' => $recipient->id,
            'channel' => 'WHATSAPP',
            'template_key' => $templateKey,
            'message' => $message,
            'status' => 'PENDING',
            'tries' => 0,
        ]);

        return $this->deliverLog($log, $recipient);
    }

    public function resendLog(NotificationLog $log): NotificationLog
    {
        $log->loadMissing('recipient');

        return $this->deliverLog($log, $log->recipient);
    }

    protected function deliverLog(NotificationLog $log, ?User $recipient): NotificationLog
    {
        $driver = (string) config('services.whatsapp.driver', 'log');
        $url = (string) config('services.whatsapp.url', 'https://api.fonnte.com/send');
        $token = config('services.whatsapp.token');
        $phone = $this->normalizePhone((string) ($recipient?->phone ?? ''));
        $message = $log->message;

        $log->increment('tries');

        if ($phone === '' || strlen($phone) < 10 || strlen($phone) > 15) {
            $log->update([
                'status' => 'FAILED',
                'error_message' => 'Nomor WhatsApp penerima tidak valid.',
            ]);

            return $log->fresh();
        }

        // Mode simulasi/log jika belum memakai API Gateway nyata
        if ($driver === 'log' || empty($token)) {
            Log::info('[WhatsApp Simulation] Notifikasi tidak dikirim ke gateway eksternal.', [
                'driver' => $driver,
                'phone' => $phone,
                'recipient_id' => $recipient?->id,
                'template_key' => $log->template_key,
                'message' => $message,
            ]);

            $log->update([
                'status' => 'PENDING',
                'error_message' => empty($token) && $driver !== 'log'
                    ? 'WHATSAPP_API_TOKEN belum dikonfigurasi.'
                    : 'Mode simulasi (WHATSAPP_DRIVER=log). Isi WHATSAPP_DRIVER & WHATSAPP_API_TOKEN di .env untuk pengiriman nyata.',
            ]);

            return $log->fresh();
        }

        try {
            $response = match ($driver) {
                'fonnte' => Http::timeout(5)
                    ->withHeaders(['Authorization' => $token])
                    ->asForm()
                    ->post($url, [
                        'target' => $phone,
                        'message' => $message,
                        'countryCode' => '62',
                    ]),
                'wablas' => Http::timeout(5)
                    ->withHeaders(['Authorization' => $token])
                    ->asForm()
                    ->post($url, [
                        'phone' => $phone,
                        'message' => $message,
                    ]),
                default => Http::timeout(5)
                    ->withToken($token)
                    ->post($url, [
                        'phone' => $phone,
                        'message' => $message,
                    ]),
            };

            $body = $response->json();
            $fonnteFailed = $driver === 'fonnte' && is_array($body) && array_key_exists('status', $body) && $body['status'] === false;

            if ($response->successful() && ! $fonnteFailed) {
                $log->update([
                    'status' => 'SENT',
                    'error_message' => null,
                ]);
            } else {
                $reason = is_array($body) && isset($body['reason'])
                    ? (string) $body['reason']
                    : "HTTP {$response->status()}: ".substr($response->body(), 0, 200);

                $log->update([
                    'status' => 'FAILED',
                    'error_message' => $reason,
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('[WhatsApp Gateway Error] '.$e->getMessage(), [
                'phone' => $phone,
                'recipient_id' => $recipient?->id,
            ]);

            $log->update([
                'status' => 'FAILED',
                'error_message' => $e->getMessage(),
            ]);
        }

        return $log->fresh();
    }

    public function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }
}
