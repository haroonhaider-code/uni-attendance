{{-- 403 error page (UX review should-fix 24, 2026-12-12):
     sirf code aur chhota sa message yahan hai, asal shakal
     errors/branded mein hai taake chaaron error page ek jaise
     rahen. Yahan lamba text NAHI likhna. --}}
@include('errors.branded', ['code' => '403', 'heading' => 'Access denied', 'message' => 'You do not have permission to open this page.'])
