<!doctype html>
<html>
<body style="font-family:Arial,sans-serif;color:#1f2937">
  <h2>Welcome to OrgTrack</h2>
  <p>Hello {{ $recipient->name }},</p>
  <p>You have been invited as <strong>{{ $recipient->roleLabel() }}</strong>.</p>
  @if($assignmentLabel)
    <p><strong>Assignment:</strong> {{ $assignmentLabel }}</p>
  @endif
  @if($recipient->school_year)
    <p><strong>Academic year:</strong> {{ $recipient->school_year }}</p>
  @endif
  <p>Create your password using the secure button below:</p>
  <p><a href="{{ $activationUrl }}" style="display:inline-block;background:#ea580c;color:white;padding:12px 18px;text-decoration:none;border-radius:6px">Activate Account</a></p>
  <p>This invitation expires in {{ $expiryHours }} hours. It can only be used once.</p>
  <p>For security, OrgTrack will never ask you to send passwords by email.</p>
</body>
</html>
