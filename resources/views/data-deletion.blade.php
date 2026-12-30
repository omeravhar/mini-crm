<!doctype html>
<html lang="he" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>מחיקת נתונים | {{ config('app.name', 'EasyCRM') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<main class="container py-5" style="max-width: 760px">
    <div class="card border-0 shadow-sm">
        <div class="card-body p-4 p-md-5">
            <h1 class="h3 mb-3">בקשת מחיקת נתונים</h1>
            <p>ניתן לבקש למחוק את הנתונים האישיים שלך מהמערכת, כולל פרטי החשבון, פרטי קשר, לידים ולקוחות המשויכים אליך, בכפוף לחובות משפטיות ולנתונים הנדרשים לתיעוד.</p>
            <p class="text-muted">בקשות נבדקות ומטופלות בדרך כלל בתוך 30 ימים. ייתכן שניצור איתך קשר כדי לאמת את זהותך.</p>

            @if (session('deletion_submitted'))
                <div class="alert alert-success" role="status">
                    בקשת המחיקה התקבלה בהצלחה. נשמור את פרטי הבקשה לצורך טיפול וניצור קשר אם יידרש אימות נוסף.
                </div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif

            <form method="post" action="{{ route('data-deletion.store') }}" class="mt-4">
                @csrf
                <div class="mb-3"><label for="name" class="form-label">שם מלא</label><input id="name" name="name" value="{{ old('name') }}" class="form-control" required maxlength="255"></div>
                <div class="mb-3"><label for="email" class="form-label">כתובת אימייל</label><input id="email" name="email" type="email" value="{{ old('email') }}" class="form-control" required maxlength="255"></div>
                <div class="mb-3"><label for="reason" class="form-label">פרטים נוספים (לא חובה)</label><textarea id="reason" name="reason" rows="4" maxlength="2000" class="form-control">{{ old('reason') }}</textarea></div>
                <div class="form-check mb-4"><input id="confirmation" name="confirmation" type="checkbox" value="1" class="form-check-input" required><label for="confirmation" class="form-check-label">אני מאשר/ת שהבקשה מתייחסת לנתונים האישיים שלי.</label></div>
                <button type="submit" class="btn btn-danger">שליחת בקשת מחיקה</button>
            </form>
        </div>
    </div>
</main>
</body>
</html>
