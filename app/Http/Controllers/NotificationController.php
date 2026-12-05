<?php
// In-app notifications dekhne aur read karne ka controller — sirf apni, kisi aur ki nahi.
namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * In-app notifications ka controller (Panel P1 fix, 2026-12-03).
 *
 * Sirf database notifications — koi email/SMTP nahi. Har user sirf apni
 * notifications dekhta hai; read karna login user tak mehdood hai, taake
 * koi user kisi aur ki notifications parh ya read na kar sake.
 */
class NotificationController extends Controller
{
    /**
     * Apni in-app notifications ki list dikhata hai (20 per page).
     */
    public function index()
    {
        $notifications = auth()->user()->notifications()->paginate(20);

        return view('notifications.index', ['notifications' => $notifications]);
    }
    /**
     * Aik notification ko read karta hai — sirf apni, id bhi apni list se milni chahiye.
     */
    public function markRead(Request $request, string $id)
    {
        $notification = auth()->user()->notifications()->where('id', $id)->firstOrFail();
        $notification->markAsRead();

        return back()->with('success', 'Notification marked as read.');
    }
    /**
     * Apni saari unread notifications aik saath read karta hai.
     */
    public function markAllRead()
    {
        auth()->user()->unreadNotifications->markAsRead();

        return back()->with('success', 'All notifications marked as read.');
    }
}
