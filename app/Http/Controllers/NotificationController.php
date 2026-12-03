<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * In-app notifications (Panel P1 fix, 2026-12-03).
 *
 * Database notifications only — no email/SMTP. A user sees only their
 * own notifications; marking read is scoped to the logged-in user, so
 * one user can never mark (or read) another user's notifications.
 */
class NotificationController extends Controller
{
    public function index()
    {
        $notifications = auth()->user()->notifications()->paginate(20);

        return view('notifications.index', ['notifications' => $notifications]);
    }

    public function markRead(Request $request, string $id)
    {
        $notification = auth()->user()->notifications()->where('id', $id)->firstOrFail();
        $notification->markAsRead();

        return back()->with('success', 'Notification marked as read.');
    }

    public function markAllRead()
    {
        auth()->user()->unreadNotifications->markAsRead();

        return back()->with('success', 'All notifications marked as read.');
    }
}
