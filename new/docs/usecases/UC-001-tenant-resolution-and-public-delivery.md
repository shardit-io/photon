# UC-001: Tenant Host Resolution and Public Delivery

**Primary Actor:** Public Web Visitor / Client Application  
**Constrained by:** [[D-001]], [[D-002]]  
**Serviced by:** [[FL-001]], [[FL-002]]

## Description
A public visitor requests a URL path. The backend resolves the tenant identity from the request host domain, identifies the active site release, and delivers the compiled page delivery artifact.

## Preconditions
- The host domain is bound to an active tenant in the control plane map.
- The target site has a compiled current release.

## Main Success Scenario
1. Visitor sends an HTTP request specifying the target host domain header.
2. The perimeter resolver matches the host domain to the tenant context (via [[FL-002]]).
3. The database routing context switches to the tenant database.
4. The delivery engine fetches the pre-compiled delivery artifact for the requested route path.
5. The public delivery response returns the page payload to the client.

## What Must Hold
- Requests carrying unmapped host headers MUST fail closed (HTTP 404 or 403).
- Delivery resolution MUST NOT execute runtime block tree compilation during public read requests.
