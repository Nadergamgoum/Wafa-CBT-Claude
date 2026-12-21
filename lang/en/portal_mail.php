<?php

// Service-request and account e-mails. Neutral wording only: never personal, medical or document details.
// Placeholders: :reference, :type, :status. WAFA Admin → Client portal → Request notifications can override each text.
return [
    'submitted' => ['title' => 'New request (to WAFA)', 'subject' => 'New service request :reference', 'line' => 'A new :type request has been submitted in the client portal.'],
    'urgent' => ['title' => 'Urgent request (to WAFA)', 'subject' => 'URGENT service request :reference', 'line' => 'An urgent :type request has been submitted in the client portal.'],
    'client_documents' => ['title' => 'Client uploaded documents (to WAFA)', 'subject' => 'Documents received for :reference', 'line' => 'The client has added documents to request :reference.'],
    'message_to_wafa' => ['title' => 'Client message (to WAFA)', 'subject' => 'Client update on :reference', 'line' => 'The client has updated request :reference.'],
    'assigned' => ['title' => 'Request assigned (to WAFA)', 'subject' => 'Request :reference assigned to you', 'line' => 'Request :reference has been assigned to you.'],
    'documents_requested' => ['title' => 'Documents requested (to client)', 'subject' => 'Action needed on your request :reference', 'line' => 'WAFA needs additional information or documents for your :type request.'],
    'status' => ['title' => 'Status update (to client)', 'subject' => 'Update on your request :reference', 'line' => 'The status of your :type request is now: :status.'],
    'message_to_client' => ['title' => 'New message (to client)', 'subject' => 'New message on your request :reference', 'line' => 'WAFA has replied to your :type request.'],
    'invite' => ['title' => 'Portal invitation (to client)', 'subject' => 'You have been invited to the WAFA client portal', 'line' => 'A colleague has created a portal account for you. Use the button below to choose your password. The link expires in 72 hours.'],
    'email_verify' => ['title' => 'Confirm new e-mail (to client)', 'subject' => 'Confirm your new portal e-mail address', 'line' => 'Use the button below to confirm this address for your WAFA client portal account. The link expires in 60 minutes.'],
    'email_changed' => ['title' => 'E-mail changed (to previous address)', 'subject' => 'Your portal e-mail address was changed', 'line' => 'The e-mail address of your WAFA client portal account has been changed. If this was not you, contact WAFA immediately.'],
    'password_changed' => ['title' => 'Password changed (to client)', 'subject' => 'Your portal password was changed', 'line' => 'The password of your WAFA client portal account has just been changed. If this was not you, contact WAFA immediately.'],
    // V5.2: Support Center tickets (neutral wording: reference and status only).
    'support_opened' => ['title' => 'New support ticket (to WAFA)', 'subject' => 'New support ticket :reference', 'line' => 'A new support ticket has been opened in the client portal.'],
    'support_client_reply' => ['title' => 'Client reply on a ticket (to WAFA)', 'subject' => 'Client reply on ticket :reference', 'line' => 'The client has replied to support ticket :reference.'],
    'support_reply' => ['title' => 'Reply on a ticket (to client)', 'subject' => 'WAFA replied to your ticket :reference', 'line' => 'WAFA has replied to your support ticket :reference.'],
    'support_info' => ['title' => 'Information requested (to client)', 'subject' => 'Action needed on your ticket :reference', 'line' => 'WAFA needs more information about your support ticket :reference.'],
    'support_status' => ['title' => 'Ticket status (to client)', 'subject' => 'Update on your ticket :reference', 'line' => 'The status of your support ticket :reference is now: :status.'],
];
