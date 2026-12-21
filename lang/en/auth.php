<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used during authentication for various
    | messages that we need to display to the user. You are free to modify
    | these language lines according to your application's requirements.
    |
    */

    'failed' => 'These credentials do not match our records. If you have only just registered, confirm your email address first - in that case we have sent you the link again.',
    'password' => 'The provided password is incorrect.',
    'two_factor_code' => 'One-time code',
    'two_factor_failed' => 'The password or one-time code is incorrect.',
    'logout_confirmation' => 'You are logged in as :user. Do you want to log out?',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',
    'forgot_password_text' => 'Forgot your password? No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.',
    'verification_text' => 'Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn\'t receive the email, we will gladly send you another.',
    'verification_link_sent_text' => 'A new verification link has been sent to the email address you provided during registration.',

    'verification_mail_subject' => 'Confirm email address',
    'verification_mail_line_between_greeting_and_action' => 'Please click the button to confirm your email address and activate your account in the StuMV.',
    'verification_mail_button_action' => 'Confirm email address',
    'verification_mail_line_after_action' => 'If you did not create an account in the StuMV, you do not need to do anything further.',

    'forgot_password' => 'Forgot your password?',
    'send_verification_email' => 'Send verification Email',
    'log_in' => 'Log in',
    'or_log_in_with' => 'or log in with',
    'log_out' => 'Log out',
    'username_or_mail' => 'Username or Mail',
    'reset_password' => 'Reset Password',
    'send_reset_link' => 'Send Reset Link',
    'sign_up_prompt' => 'Sign up',
    'log_out_button' => 'Log out',
    'confirm_logout_title' => 'Confirm logout',
    'pick_realm_label' => 'Community',
    'pick_realm_placeholder' => 'Select a community',
    'pick_realm_continue' => 'Continue',

    'authorize_heading' => 'Information Sharing',
    'authorize_access_notice' => 'You are about to access this service:',
    'authorize_permissions_notice' => 'This service can access the following information:',
    'authorize_reject' => 'Reject',
    'authorize_accept' => 'Accept',

    'scope_openid' => 'OpenID Connect',
    'scope_openid_detail' => 'Confirms your identity so this service knows who is signing in',
    'scope_profile' => 'Profile information',
    'scope_profile_detail' => 'Your name, username and profile picture',
    'scope_email' => 'Email address',
    'scope_email_detail' => 'Your email address and whether it has been verified',
    'scope_phone' => 'Phone number',
    'scope_phone_detail' => 'Your phone number',
    'scope_address' => 'Address',
    'scope_address_detail' => 'Your street address, postal code and city',
    'scope_committees' => 'Committees and roles',
    'scope_committees_detail' => 'The committees and roles you hold within this community',
    'scope_groups' => 'Groups',
    'scope_groups_detail' => 'The groups you are a member of',
    'scope_users' => 'Accounts',
    'scope_users_detail' => 'Directory information about members of this community (name, username and course of study)',

    'claim_name' => 'Name',
    'claim_given_name' => 'First name',
    'claim_family_name' => 'Last name',
    'claim_preferred_username' => 'Username',
    'claim_picture' => 'Profile picture',
    'claim_email' => 'Email',
    'claim_email_verified_suffix' => 'verified',
    'claim_phone_number' => 'Phone',
    'claim_address' => 'Address',
    'claim_groups' => 'Groups',
    'session_outdated' => 'Your session is no longer valid. Please log in again.',
    'failed_logins_since_last' => '{1} There was one failed sign-in attempt since your last sign-in.|[2,*] There were :count failed sign-in attempts since your last sign-in.',
];
