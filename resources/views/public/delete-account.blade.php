<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Account Deletion — UVCHM</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width: 520px;">
    <div class="card shadow-sm">
        <div class="card-body p-4">
            <h1 class="h4 mb-3">Request Account Deletion</h1>
            <p class="text-muted small">Verify your registered 10-digit mobile number via OTP to submit an account deletion request.</p>

            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0 pl-3">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if(! session('otp_sent'))
                <form action="{{ route('public.delete-account.request-otp') }}" method="POST">
                    @csrf
                    <div class="form-group">
                        <label for="mobile">Registered Mobile Number</label>
                        <input type="text" id="mobile" name="mobile" class="form-control" value="{{ old('mobile') }}" placeholder="10-digit mobile number" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Send OTP</button>
                </form>
            @else
                <form action="{{ route('public.delete-account.submit') }}" method="POST">
                    @csrf
                    <input type="hidden" name="mobile" value="{{ session('mobile', old('mobile')) }}">
                    <div class="form-group">
                        <label for="otp">6-Digit OTP</label>
                        <input type="text" id="otp" name="otp" class="form-control" maxlength="6" required>
                    </div>
                    <div class="form-group">
                        <label for="reason">Reason (optional)</label>
                        <textarea id="reason" name="reason" class="form-control" rows="3">{{ old('reason') }}</textarea>
                    </div>
                    <button type="submit" class="btn btn-danger btn-block">Submit Deletion Request</button>
                </form>
            @endif
        </div>
    </div>
</div>
</body>
</html>
