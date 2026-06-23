#!/bin/bash
# blocpoint-deploy.sh
# Trigger the secure deployment webhook on the live server

# Replace with your actual live domain
APP_URL="https://test.bisbsboss.com"
# Must match the DEPLOYMENT_SECRET in your server's .env 
SECRET="TLJvIqKzhDeUZODBDMchHFkyTCGJcPXAvnBDNKIebzsOFUUKnahyyosBSReNTh"

echo "Triggering API Deployment Webhook..."
curl -X POST "${APP_URL}/api/v1/system/deploy" \
     -H "Authorization: Bearer ${SECRET}" \
     -H "Accept: application/json"

echo -e "\n\nDeployment requested."

# https://test.bisbsboss.com/api/v1/system/deploy?token=TLJvIqKzhDeUZODBDMchHFkyTCGJcPXAvnBDNKIebzsOFUUKnahyyosBSReNTh
