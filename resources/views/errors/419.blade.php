{{-- 419 error page (UX review should-fix 24, 2026-12-12):
     sirf code aur chhota sa message yahan hai, asal shakal
     errors/branded mein hai taake chaaron error page ek jaise
     rahen. Yahan lamba text NAHI likhna. --}}
@include('errors.branded', ['code' => '419', 'heading' => 'Session expired', 'message' => 'Please go back and try again.'])
