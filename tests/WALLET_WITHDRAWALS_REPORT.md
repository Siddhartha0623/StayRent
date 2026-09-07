# StayRent — Service Provider Earnings & Withdrawal System (Phase Report)

## A. Objective
Implement a complete Service Provider Earnings + Withdrawal system across the
mobile app (`service_provider_app`), the REST API, and the admin portal:
wallet-backed balance, UPI/Bank withdrawal requests, an admin lifecycle
(`pending → processing → completed/failed/cancelled`), an admin management page,
and a backend test suite. Financial state reuses the existing ledger
(`provider_wallets`, `provider_withdrawals`, `wallet_transactions`) rather than
introducing duplicate tables.

## B. Financial Architecture
- **Balance model**: `provider_wallets.balance` holds *settled, withdrawable*
  money. `total_earned` accumulates all payouts; `total_withdrawn` accumulates
  all held/completed withdrawals.
- **Request-time hold**: a withdrawal debits `balance` and increments
  `total_withdrawn` immediately (status `pending`). Money is only released back
  on `failed`/`cancelled`/`rejected` admin actions or a provider self-cancel
  while still `pending`. A `completed` payout stays out of `balance` forever.
- **Ledger**: every mutation writes an immutable `wallet_transactions` row
  (`kind`: `hold`/`release`/`credit`/`debit`; `source`: `withdrawal`/`service`).
- **Idempotency / race safety**: wallet rows are locked `FOR UPDATE` inside a
  transaction; provider self-cancel re-checks status; admin actions enforce a
  valid from-state map; service-completion payouts are idempotent via the
  `uk_wt_credit` unique key. A parallel race test confirmed no double credit or
  overdraw (exactly one of two concurrent ₹600 requests won against ₹1000).

## C. Database Migration — `api/database/migrations/021_provider_withdrawals_upgrade.sql` (applied)
- Enum `stayrent_enum_27` extended to
  `pending | processed | rejected | processing | completed | failed | cancelled`.
- New columns on `provider_withdrawals`: `method VARCHAR(20)`,
  `upi_id VARCHAR(254)`, `upi_holder VARCHAR(255)`, `reference_id VARCHAR(255)`;
  existing rows backfilled `method='bank'`.
- Indexes: `idx_pwd_status`, `idx_pwd_provider_request`, `idx_pwd_reference`.

## D. API Endpoints (new)
| Endpoint | Method | Auth | Purpose |
|---|---|---|---|
| `api/wallet/overview.php` | GET | JWT `service_provider` | Balance, total earned/withdrawn, pending amount, recent transactions + withdrawals (masked) |
| `api/wallet/withdraw.php` | POST | JWT `service_provider` | Create withdrawal (bank or UPI), hold debit |
| `api/wallet/history.php` | GET | JWT `service_provider` | Paginated withdrawal history (masked details) |
| `api/wallet/detail.php` | GET | JWT `service_provider` | Single withdrawal detail (owner-scoped, masked); 404 unknown id / 403 other provider |
| `api/wallet/cancel.php` | POST | JWT `service_provider` | Self-cancel a *pending* withdrawal; releases hold; explicit 403 for another provider's id |

**Rules** (in `withdraw.php`): min ₹100; UPI regex
`^[a-zA-Z0-9._-]+@[a-zA-Z][a-zA-Z0-9._-]*$`; bank requires all of
`bank_name/account_holder/account_number/ifsc_code`; amount ≤ wallet balance;
wallet row locked `FOR UPDATE` before the balance check. Create returns
`id/amount/status/method/new_balance`.

## E. Admin API — `api/admin/withdrawals.php` (extended)
- GET: list with status filter
  (`pending|processing|completed|failed|cancelled|processed|rejected`), masked
  payout details, stats (pending/processing/completed totals).
- POST actions with from-state guards: `approve` (pending→processing),
  `process` (pending|processing→processing), `complete` (processing→completed,
  requires `reference_id`, sets `processed_at` + remark), `reject`
  (pending→rejected, remark), `fail`/`cancel` (pending|processing→failed/
  cancelled, remark). `reject`/`fail`/`cancel` restore balance in the same
  transaction (`GREATEST(total_withdrawn - amount, 0)`), write a `release`
  ledger row, and notify the provider via `payment_notify`. Invalid transitions
  return HTTP 409. Provider roles get HTTP 403.

## F. Admin Portal
- `admin/pages/withdrawals.php`: 4 stat cards, status filter, paginated table
  showing provider, method badge, masked details, amount, status badge, ref ID,
  requested date; row actions (approve/reject/cancel on pending;
  complete/fail on processing); `completeModal` (reference_id + remark) and
  `remarkModal` (reject/cancel/fail reason); JS calls
  `/api/admin/withdrawals.php` with `csrfAppend` and `showToast`.
- `admin/includes/sidebar.php`: **Withdrawals** entry added after Commissions.
- `admin/assets/css/style.css`: `badge-processing`, `badge-failed`,
  `badge-info` added.

## G. Mobile App (`mobile/service_provider_app`)
- **Layer**: `lib/models/wallet.dart` (WalletSummary, Withdrawal with
  `maskedDisplay`/`statusLabel`); `lib/services/wallet_service.dart`
  (getOverview/getHistory/requestWithdrawal/cancelWithdrawal);
  `lib/providers/wallet_provider.dart` (WalletNotifier: fetchSummary,
  fetchHistory, refreshAll).
- **Constants/routes**: `lib/config/constants.dart` wallet endpoint paths;
  `lib/config/routes.dart` routes `/withdraw` and `/withdrawal-history`.
- **UI**: `lib/screens/wallet/withdrawal_screen.dart` (balance card, amount
  min ₹100 / max balance, UPI↔Bank toggle with VPA + IFSC validation, a
  **confirmation step** that summarizes amount/method/destination with
  *Confirm & Submit* / *Edit Details* before the API call, then a success view
  with Request ID `#id`, status: Pending, new balance, Done → Earnings);
  `lib/screens/wallet/withdrawal_history_screen.dart` (status colors, masked
  details, ref ID, pull-to-refresh, pagination, tap-to-open detail);
  `lib/screens/wallet/withdrawal_detail_screen.dart` (full details: amount,
  method, masked destination, holder, IFSC/UPI, requested/processed dates,
  transaction reference, admin remark);
  `lib/screens/earnings/earnings_screen.dart` (wallet section labeled
  **Available to Withdraw**, pending chip, **Withdraw Money** button, total
  earned/withdrawn, and an inline **Recent Withdrawals** list showing
  amount/method/date/status with a View All link).

## H. Quality Gates
- `flutter analyze --no-pub`: **0 errors, 0 warnings** (77 pre-existing-style
  `withOpacity` deprecation infos).
- `flutter build apk --debug`: **SUCCESS** —
  `build/app/outputs/flutter-apk/app-debug.apk` (~220 MB, debug).
- PHP lint: all changed files pass `php -l`.

## I. Backend Test Results — `tests/test_wallet_e2e.php`
**63/63 passed** against the live dev DB + running `php -S 0.0.0.0:8000`:
unauth 401 / bad token 401; overview zero-balance; amount validation
(zero/negative/below-min); missing IFSC & invalid UPI VPA 422; bank + UPI
withdrawals hold balance; insufficient balance & overdraw rejected; ledger
`hold` rows recorded; history masking; provider self-cancel restores balance;
cancel of non-existent row 404; provider→admin endpoint 403; admin
approve→processing; complete-without-reference 422; complete→completed with
reference; double-complete 409; completed keeps money out; fail→failed and
cancel→cancelled restore balance; admin status filter; service completion
credits exact net payout (10% commission effective) and re-complete is blocked
by `uk_wt_credit` (no double payout); withdrawal-detail endpoint (own 200
masked, nonexistent 404, invalid id 422); **cross-provider isolation** (a
second throwaway provider gets 403 when cancelling/viewing another provider's
withdrawal and its overview is isolated); and **pending/unsettled earnings
are not withdrawable** (an accepted ₹5000 service changes neither the overview
balance nor allows a withdrawal).

**Parallel race test** (standalone harness): two concurrent ₹600 withdrawals
against ₹1000 → exactly one 200, one 422, final balance ₹400 (no double credit
or overdraw).

Teardown verified: `provider_withdrawals`, test service requests, the
throwaway provider, and `wallet_transactions` all return to zero after the
suite.

## J. Limitations / Real-Payout Integration Notes
- No live payout provider (RazorpayUPI/UPI switch, S2S) is wired; `complete`
  only records `reference_id` + `processed_at` and the status transition. The
  money was already debited at request time, so reconciliation is
  status-driven: `completed` = paid out; `failed/cancelled/rejected` = refunded.
- `api/wallet/cancel.php` (provider self-cancel) does not push a `payment_notify`
  row (admin transitions do); the ledger row is authoritative.
- Only *settled* `balance` is withdrawable; pending service incomes are not
  visible as withdrawable (documented model).
- Dev demo provider (`demo.provider01@stayrent.test`, password `Demo@123`) is
  the canonical test subject; its wallet starts at 0 and tests fund/reset it
  deterministically.