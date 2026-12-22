# Portal Saya V2: preparation only

No runtime files are changed. Do not deploy or merge this branch as a release. The private portal and its seeded accounts/orders are not a data migration.

Verified read-only before preparing: live status returns Rumah inactive and setup unavailable. Existing `beli` writes Rumah orders without a supplier and does not run the V2 rank workflow.

Run `php docs/portal-saya-v2/test-rank-policy.php` (24 cases).

## Integrate before any public switch
1. Provision the real owner-controlled Rumah/HQ account securely, with verified access from the intended sign-in route; require actual inventory and authorized fulfillment operators.
2. Attach the experimental rules only to the approved product and eligible stock purchase flow, with explicit account eligibility. Use authoritative rank, immutable order price and supplier, and real inventory records. Verify quote under lock, reserve sellable stock with idempotency, record payment/dispatch and apply rank atomically. Serialize concurrent qualifying orders. Do not use pilot credentials or include pilot DB in backups intended for migration.
3. Keep introducer separate from the HQ-assigned supplier; future-only routing and inventory transfers, received eligible RM85 stock only, block shortage instead of falling back. Separate physical receipt (available stock) from payment plus stock-out (qualifying units). Refund, replacement, credit and late-in-flight orders require explicit rollout rules and audited handling; this module does not implement them.
4. Exercise real-login route against isolated storage with synthetic accounts, unauthorized access denial, two concurrent inventory orders, repeat payment/dispatch, exact 118 HQ queue, old receipt preservation, receipt availability, rollback and no pending registration/payment leaks. Verify the applicable terms and fulfillment arrangements before enabling real money.
5. Back up and test rollback. Turn on verified HQ access first, then limited invited members only after the integrated tests. Keep public registration and checkout separate from the first portal release.
