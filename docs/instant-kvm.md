# Instant KVM

## Scope and integration

Implements the supplied Instant KVM specification in both **Client → Manage Server → KVM** and **Admin → ReliableSite → Manage Servers → KVM**. The new **Open Instant KVM** link is displayed only after authorized, active server/capability verification. Opening that link is the explicit launch action: the authenticated dedicated-page GET only renders the view, then its JavaScript automatically sends one CSRF-protected POST and mounts the approved provider script. There is no second Launch button. Legacy KVM/IPMI remains separate and unchanged, including its enable/disable operations. Instant KVM never calls EnableKVM.

The dedicated module route is:

- Client: `modules/addons/rspanel/instant-kvm.php?mode=client&id=<WHMCS-service-id>`
- Admin: `modules/addons/rspanel/instant-kvm.php?mode=admin&id=<ReliableSite-server-id>`

No native WHMCS files, database schema, hooks, existing API transport, or token cache are modified. No migration/activation is required. Deploy only module source/assets; do not publish `tests/` or documentation as public endpoints. This implementation requires WHMCS 8's `CurrentUser` and user/client permission models, PHP cURL and secure random bytes.

## Scope ledger

| Behavior | Class / provenance | Baseline → candidate | Evidence / residual |
|---|---|---|---|
| Client/admin Instant KVM entry points | approved_requirement: delegated user request and supplied spec §§2–4 | Legacy-only → separate capability-gated console | Synthetic policy/adapter/DOM tests; live WHMCS tab QA pending |
| Authorization, CSRF, IP trust, limits, origins, no-store | approved_requirement: user security acceptance criteria and spec §6 | No Instant KVM endpoint → guarded module-only GET/POST | Synthetic rejection tests; staging identity/proxy/header checks pending |
| Safe token/launch transport | approved_requirement: inspect logging wrapper, no secrets logged, spec §§1,3,5 | Existing unsafe legacy transport bypassed → isolated verified TLS/no retries | Synthetic success/error fixtures; actual provider lifecycle not exercised |
| Single-action, edge-to-edge console | approved_requirement: user requested removal of the second Launch click and white borders in both admin/client areas | Shared dedicated view automatically POSTs once after opening; full-viewport host with minimal loading/error state and explicit pre-mount retry | Synthetic browser/DOM/layout tests; provider Shadow DOM and live controls untouched |
| Legacy transport logging/TLS behavior | needs_approval: discovered baseline defect, no authority to change | Unchanged | Reported below, not repaired or expanded into unrelated cleanup |

## Security boundaries

- Each GET/POST resolves the authenticated WHMCS identity afresh. Clients must own an **Active** service mapped in `mod_reliablesite_orders`. Any mapped hosting addon must also be Active. Account owners or associated users with `manageproducts` may proceed; unauthorized users and other accounts cannot choose a provider server ID. Admins must be enabled and have their exact role ID in the module's WHMCS **Addon Modules → Access Control** roles. Client and admin contexts are explicit, not inferred from an `rsid` request.
- Service and provider IDs must be canonical positive decimal int32 values. No casts that accept malformed input. Provider `GET /Server/{id}` must return the same ID, `status: "Active"` and boolean `instantKvmAvailable: true`. This detail schema includes both capability flags in the retrieved OpenAPI. Other status spellings fail closed; confirm the active literal in staging.
- POST uses a random, session-bound CSRF token and a principal-wide (across tabs/sessions/servers) **3 attempts/60 seconds** file-backed limit. Client principal = account ID; admin principal = administrator ID. Failed requests consume a slot. This is a local application policy, **not a claimed provider limit**. `flock` serializes counter access. An unavailable limiter fails closed. Default storage is a private install-specific directory under PHP's temporary directory. Counters store only start time/hits under a hashed principal filename, never credentials, IPs or launch URLs. Counters persist as one small file per principal; expired counters reset in place. Preserve the directory during active use; clearing it resets the limit. Multi-node deployments MUST configure a shared private `rateDirectory` with reliable flock semantics; node-local temporary storage limits per node only.
- Responses (including errors) set `Cache-Control: no-store`, `Pragma: no-cache` and `Referrer-Policy: no-referrer`. No API key/JWT or provider payload reaches the browser except the approved, exact `JavascriptUrl`. Only controlled error messages are exposed. No module/activity logging is used by this path.

## Configuration and IP trust

Copy `instant-kvm.config.php.example` to **`instant-kvm.config.php` in this module directory**, then edit only that module-local file. It is git-ignored. Never change WHMCS native configuration for this integration. Keys:

- `origins`: exact lowercase HTTPS provider origins, without path/trailing slash/wildcards. The only default is the previously tested `https://kvmproxy-ny1.reliablesite.net`. A new datacenter must be independently verified before adding its exact origin. HTTPS and exact origin are checked on server and browser; credentials/fragments/control characters in a returned URL are rejected. The returned URL/query is not reconstructed or rewritten. Default HTTPS port should be omitted in configured origins.
- `trustedProxies`: exact literal immediate peer IPs only (no CIDRs). Empty by default. Normally only `REMOTE_ADDR` is used; `X-Forwarded-For`, `Forwarded`, `X-Real-IP`, etc. cannot override it. For an explicitly trusted peer only, `X-Forwarded-For` MUST contain one literal IPv4/IPv6 address. Missing headers, comma chains, whitespace, hostnames, CIDR and address-plus-port are rejected, not normalized. The edge MUST strip inbound forwarding headers and overwrite this one header with the verified public browser IP. Do not simply trust a user-supplied header or every address on a shared network. IPv6 textual spelling is preserved. If the webserver already safely rewrites `REMOTE_ADDR`, leave this list empty. Configure the edge separately through an approved infrastructure change.
- `rateDirectory`: optional private filesystem directory described above.

The browser cannot choose `sourceIP`. API/backend outbound IP is used only for ReliableSite API-key allowlisting, not as a substitute for the browser's public IP. VPN changes, NAT and differing IPv4/IPv6 egress require an authorized browser test. Literal validation does not claim an IP is publicly routable; deployment must supply the correct external browser IP.

## Transport and lifecycle

The existing `reliableSiteAPI::callAPI()` logs full responses, and its token helper can log key-bearing token URLs on errors. Both also disable TLS verification. **Those pre-existing paths are unchanged and should be reviewed separately with approval.** Instant KVM deliberately does not call either helper. It reads the already configured key server-side, uses TLS peer/host verification, `Accept: application/json`, bounded connect/read timeouts, and no redirects/retries. Token POST uses the `ApiKey` query parameter; JWT comes from `message` and returned expiry is checked. The token is request-local, never persisted or sent to the browser.

Launch is a single bodyless POST with `sourceIP`, after a fresh capability check. HTTP 400/401/409/429/502, non-JSON/WAF HTML, malformed JSON, application `status !== true`, missing/case-mismatched `JavascriptUrl` and unapproved origins fail safely. A 401 is not blindly treated as expired JWT. Transport timeout has an unknown launch outcome. There is no automatic retry or undocumented idempotency key. The user may explicitly request another launch after waiting; the local limiter still applies.

The dedicated page excludes WHMCS chrome/analytics and uses a full-viewport host without a header, white panel, outer padding or instructional copy. A minimal accessible loading/error status is shown until the provider script loads; the status then hides, leaving the viewport to the provider. Only failures before script insertion expose an explicit retry button. There are no automatic retries. Provider-owned internal layout/Shadow DOM is not restyled. It appends the exact approved script URL with `data-target="instant-kvm"` and `referrerPolicy="no-referrer"`; no iframe. It mounts at most once per document. After script load/failure, close the page and open a fresh one rather than remove/remount the widget. The provider owns Shadow DOM, token redemption, secure WebSockets, Disconnect and page-exit cleanup. Script load success is **not** proof of video/session connectivity. No internal session endpoint is called; closing a tab does not prove unused tokens were revoked. Token TTL and concurrent/provider rate limits are undocumented; no values are invented.

Provider JavaScript executes in this dedicated page's billing-origin security context. A separately isolated console origin is not implemented here. Review that trust decision before rollout. If CSP is configured upstream, validate narrowly scoped script/style/connect HTTPS and WSS allowances for approved provider origins, including the widget's inline styles. Do not disable CSP broadly. Exclude this route and outbound token/launch traffic from body capture, analytics and APM traces; redact API-key query strings, Authorization and launch URLs in infrastructure logs. Browser/network screenshots and HAR files may themselves contain launch credentials.

## Verification / review handoff

All automated provider fixtures are explicitly **synthetic**. They do not prove live launch, video, WebSocket, CORS, CSP or source-IP binding behavior.

```sh
php tests/instant-kvm.php
php tests/instant-kvm-adapter.php
node tests/instant-kvm-js.cjs
php tests/instant-kvm-layout.php
node --check templates/js/instant-kvm.js
php -l lib/InstantKvm.php
php -l lib/instant_kvm.php
php -l instant-kvm.php
git diff --check
```

For a local rendered view with an intentionally failing synthetic POST (no WHMCS bootstrap/provider calls):

```sh
php -S 127.0.0.1:18763 tests/instant-kvm-view.php
# Open http://127.0.0.1:18763/fixture
# Open http://127.0.0.1:18763/fixture?unavailable=1 for the unavailable state.
```

The fixture is restricted to PHP's CLI server and loopback clients. It uses the real dedicated view/CSS/JS. Verify desktop/mobile wrapping and explicit retry messages without mounting provider code.

Before production rollout, independently review the diff, then use approved staging deployment and an authorized active test server to verify: client ownership and member permissions, suspended service/addon rejection, an admin with/without module Access Control, expired/logout session, CSRF rejection, the fourth launch attempt within one minute, exact browser public IP through the approved proxy, one deliberate live launch, provider origin, console/video/WebSockets/CSP, and Disconnect. Do not exercise power, keyboard or media operations without separate approval. Confirm existing client/admin KVM tab layouts against baseline screenshots at narrow and desktop widths. The initial implementation and independent review were source-only.

### Single-action UX verification

The subsequent UX-only revision changes the shared view, stylesheet and browser controller, not the endpoint or either area's Open link. **Opening the live dedicated page in a JavaScript-enabled browser now requests a launch automatically.** A raw authenticated GET still never launches server-side; do not use live browser navigation for passive layout QA.

Local synthetic verification covered automatic POST, duplicate-submit suppression, explicit retry only, exact provider URL/origin checks, at-most-once mount, script-load failure and unavailable rendering. Baselines were captured before edits, then loading/error/script-error/unavailable/synthetic-mounted states were captured at 320×568, 390×844, 768×1024, 1366×768 and 1920×1080. The host occupies the full viewport with no page horizontal overflow. Evidence, request/mount metrics and the synthetic browser hook are under `/home/ubuntu/.hermes/cache/instant-kvm-ux-qa/`. These tests do not load provider code or prove the provider's internal sizing/video behavior. The UX revision has not been deployed; independent review and authorized live confirmation remain pending.

### Initial development deployment verification

The reviewed runtime files were subsequently deployed to the development WHMCS module directory, with byte-for-byte comparison against source. No native WHMCS files, database records, or legacy KVM settings were changed. Tests and documentation were not published as web endpoints.

Observed on the real development installation:
- The authenticated admin KVM tab shows the capability-gated Instant KVM link for the checked eligible server; the legacy KVM controls remain separate. A desktop baseline/final comparison preserved navigation and layout.
- The initial dedicated admin console GET rendered the ready state using the configured backend API credential, validating the provider's active/capability response without creating a launch.
- A deliberately invalid CSRF POST returns HTTP 403 and `Cache-Control: no-store`.
- Unauthenticated admin and client requests return HTTP 401 and `Cache-Control: no-store`.
- The dedicated live page was visually checked at 1366×768 and 390×844 with no horizontal overflow. Evidence is stored outside the repository under `/home/ubuntu/.hermes/cache/instant-kvm-qa/`.

No client accounts, hosting services, or server mappings exist in this development database, so real client ownership/member-permission tests remain blocked on suitable test data. No launch was created and no provider console was opened: video, WebSockets, browser-IP binding, CSP/CORS, and Disconnect still require an explicitly selected authorized test server/browser. Source review and ready-state rendering are not end-to-end console acceptance.
