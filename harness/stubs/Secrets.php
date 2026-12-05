<?php
// Harness stub for app/Libraries/Secret/Secrets.php, which is gitignored upstream.
// Dummy values only: CI and agents must never see the production secrets.
// If upstream code starts reading a new Secrets:: member, add a dummy here.

class Secrets
{
    const bicycle_captcha = 'harness-dummy-captcha';
    const map_access_token = 'harness-dummy-map-token';
    const region_list_secret = 'harness-dummy-region-list-secret';
    const rusa_member_api_key = 'harness-dummy-rusa-key';
    const utility = 'harness-dummy-utility';
}
