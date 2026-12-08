<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use App\Services\WhatsAppNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class NotificationLogController extends Controller
{
    public function index(): View
    {
        $logs = NotificationLog::with('recipient')
            ->latest()
            ->paginate(20);

        return view('admin.notifications.index', compact('logs'));
    }

    public function resend(NotificationLog $notificationLog, WhatsAppNotificationService $whatsAppService): RedirectResponse
    {
        if ($notificationLog->status === 'SENT') {
            return back()->with('error', 'Notifikasi ini sudah terkirim.');
        }

        $notificationLog->loadMissing('recipient');
        if (! $notificationLog->recipient || empty($notificationLog->recipient->phone)) {
            return back()->with('error', 'Nomor HP penerima tidak ditemukan.');
        }

        $result = $whatsAppService->resendLog($notificationLog);
        if ($result->status === 'SENT') {
            return back()->with('success', 'Notifikasi WhatsApp berhasil dikirim ke '.$notificationLog->recipient->phone);
        }

        return back()->with('error', 'Gagal mengirim ulang: '.($result->error_message ?? 'Unknown error'));
    }
}
