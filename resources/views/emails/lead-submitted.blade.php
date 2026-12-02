<!DOCTYPE html>
<html>
<head>
    <title>New Lead Submitted</title>
</head>
<body>
    <h1>New Contact Lead Submission</h1>

    <p><strong>Name:</strong> {{ $lead->name }}</p>
    <p><strong>Phone:</strong> {{ $lead->phone }}</p>
    <p><strong>Email:</strong> {{ $lead->email }}</p>
    <p><strong>Message:</strong> {{ $lead->message }}</p>
    <p><strong>Card UID:</strong> {{ $lead->card->uid }}</p> <!-- Може да използвате метода ->card за връзка с картата -->
</body>
</html>
