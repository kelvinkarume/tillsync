<x-mail::message>
# Join {{ $invitation->business->name }} on TillSync

You have been invited to join **{{ $invitation->business->name }}** as a **{{ ucfirst($invitation->role) }}**.

Use the invitation link below within seven days. It can only be accepted by {{ $invitation->email }}.

<x-mail::button :url="$inviteUrl">
Accept invitation
</x-mail::button>

If you were not expecting this invitation, you can ignore this email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
