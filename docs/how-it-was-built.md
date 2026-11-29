# How this was built

This project was built by one developer working with Claude Code, in short sessions between 25 and 29
November 2026. **Those are calendar dates, not full days of work:** the developer came back to give
direction, make decisions and check results, and the AI did much of the work in between. This is a
summary of how we worked, how we made decisions, what we built, which parts were required and which are
extra. It also covers what went wrong. It's based on the decision log, the working notes and the logs of
the AI sessions. It isn't a transcript.

**Short on time?** Read §3 for how decisions were made, §6 for a real run of the AI pipeline and §7 for
the mistakes we caught.

## 1. How we worked

**The developer decided what to build and what was good enough. The AI proposed options, built, tested
and reported back.**

| The developer | The AI |
|---|---|
| Chose the stack and the layers | Researched the exact versions and wrote the rules |
| Set the priorities: correct money, clear roles, few queries | Turned them into tests and limits |
| Chose between options, questioned them and rejected some | Explained the trade-offs and recommended one |
| Approved the plans for the accounts feature and the pipeline run | Built them step by step and ran the checks |
| Judged the result as a user would | Checked it in a real browser |
| Decided what to publish and when | Never pushed without being told to |

Four habits mattered most:

1. **Design first.** The requirements, rules, architecture and first decisions were written before the
   code. Then we got a working app running and improved it.
2. **Give the AI the right context, not all of it.** The
   [dependency map](../.claude/context/dependency-map.md) says who calls what, and who owns each table and
   cache key. Agents look up the few lines they need instead of rereading the code to work that out.
3. **Turn rules into checks.** For example, tests fail if a controller uses the database directly or if a
   tested endpoint runs a different number of queries than its budget.
4. **Measure, don't assume.** Most of the corrections in §3 and §7 came from running or measuring
   something.

## 2. Timeline

The dates show when each step happened, not how long it took.

| Date | What happened |
|---|---|
| 25–27 Nov | Research, requirements, rules, architecture and the first 19 decisions. No application code yet |
| 28 Nov | Dependency map and workflows, then the working app: pricing, discounts, orders, queue, web app and tests |
| 28 Nov | Visual redesign, then accounts, order history and vendor price comparison |
| 28 Nov | First version published, with setup instructions for coding agents |
| 28–29 Nov | Docker-only setup, smaller services, and a redesign for a large database, tested with 2 million offers |
| 29 Nov | Five-agent pipeline, its first real run, and a full check of these docs against the code |

## 3. How we reached decisions

[decisions.md](decisions.md) records each choice, the alternative and the reason. Replaced decisions stay
in the log, marked as replaced or changed. These examples show how we got there:

| Topic | What happened | Result |
|---|---|---|
| **Layers** | The developer's own design, set from the start: middleware → route → controller → service, and only services use the database | Decision 2, enforced by the architecture tests |
| **Caching the cheapest vendor** | The developer suggested calculating the cheapest offers in advance. The AI suggested caching them per product instead of per list, because few carts are the same | Decision 9. The idea stayed, with a different cache key |
| **Large database** | The AI called one cost tiny because the demo has only about 4 vendors per product. **The developer disagreed: design for a large production database.** In a test with 2 million offers, loading the cache at startup ran out of memory, so the AI's earlier design was replaced | Decisions 38–41, and a permanent rule in `performance.md` |
| **Accounts** | A "shopping as" menu stood in for sign-in. When the developer wanted to see a user's own orders, they asked for real accounts instead. Email verification was optional, so we left it out | Decision 27 replaced 16 |
| **Savings** | The developer wanted to show how much shoppers save. We compare with the **next-cheapest** vendor, not the most expensive, so the number isn't inflated | Decisions 28–29 |
| **Service size** | The developer asked whether each layer had a clear role. `OrderService` had grown to about 450 lines, so it was split into writing orders, reading them and building them in memory | Decision 37 |
| **State management** | The developer asked about Redux, prop drilling, `useEffect` and unnecessary API calls. The cart is the only shared state that doesn't come from the server, so Redux wasn't needed. The check also found two kinds of repeated call, which we fixed and tested | Decision 36 |
| **Vendor portal** | The developer suggested one, then dropped it because it went too far beyond the task | Not built |
| **Session security** | A late check found that each signed-in request costs one more query than the docs said. Removing it would mean turning off a security check, so the AI kept the check and corrected the docs | Decision 44 |

## 4. What was required

**Everything required is built, including the bonus items.** [requirements.md](requirements.md) links each
item to its code, and the main ones to their tests.

| Requirement | How it works |
|---|---|
| Lowest price per product | SQL Server finds the cheapest offers, and `LowestPriceStrategy` picks the winner. If prices are equal, the lower vendor id wins, so the result is always the same |
| One order, with a sub-order per vendor | `OrderService` saves them in one transaction. A database rule allows only one sub-order per vendor in each order |
| A queued job per sub-order | `NotifyVendorJob` goes onto a Redis queue after the order is saved, and a separate worker runs it. It gets up to 3 tries; if all fail, the sub-order is marked `failed` |
| Notification written to the log | One `vendor.notified` line per sub-order in `storage/logs/laravel.log`. The smoke test checks for them |
| Discount rules | Quantity, category and loyalty. Laravel's container supplies the rules, so adding one takes a class and one line to register it. A test adds a rule without changing the pricing or order code |
| Web app | Products → cart → prices, vendors and discounts → review → submit → the order and its sub-orders, with loading and error states |
| Tests | Vendor grouping, lowest price, discounts and jobs, plus much more: 202 backend and 50 frontend tests |

## 5. What's extra, and why

| Extra | Why |
|---|---|
| **No duplicate orders.** Each checkout sends a unique key | Double-clicking or retrying after a network error can't create a second order |
| **Price check at checkout** | If the total has changed, the customer must confirm the new one before the order is saved |
| **Money in whole agorot**, with one rounding rule | Avoids floating-point errors, and the totals always add up |
| **Accounts and order history** | Orders need an owner. Customers can see only their own |
| **Vendor comparison and savings** | Shows shoppers why a vendor was chosen. Each order keeps the prices from when it was placed |
| **Query budgets and caching** | Tests fail if a change adds a query to a covered endpoint |
| **Built for a large database** | Catalog and order-history pages have a size limit, and search uses an index. Measurements and limits: `performance.md` §7 |
| **Filters in the URL** | Filtered pages can be shared, and back/forward works. Built by the AI pipeline (§6) |
| **Docker-only setup** | One command, with nothing else to install. [INIT.md](../INIT.md) guides an agent through it |
| **Database diagram** | [data-model.html](data-model.html), generated from the live SQL Server schema. Open it in a browser |
| **AI pipeline** | See below |

## 6. The AI pipeline, and a real run

Near the end, the developer designed a set of specialist agents, with an orchestrator to run them:
**analyzer → planner → person approves → implementer → code reviewer → QA**. The AI built them and added
the guardrails. Each agent starts fresh and passes on one short file. The reviewer can't see the
implementer's report, and QA can't read the code. A script checks every tool call against what that role
is allowed to do. [.claude/README.md](../.claude/README.md) explains the design.

The first real task was to keep the catalog filters in the URL. Its files are in
[`.claude/runs/catalog-url-filters/`](../.claude/runs/catalog-url-filters/), and `run.md` is the log. Each
new round replaces the previous report, so these findings come from the session logs:

| Step | Result |
|---|---|
| Plan | Approved by the developer before any code was written |
| Review 1: **failed** | After going Back, old text could reappear in the search box and no longer match the results. The tests missed it |
| Review 2: **failed** | The fix worked, but broke a React rule in this project and the approved plan |
| Review 3: **failed** | A shared link could briefly say the catalog was empty while it was still loading. **The run stopped at its limit of 2 fix rounds**, and the developer allowed one more |
| Review 4: **passed** | The developer also had the lesson added to `react.md` |
| QA 1 and 2: **stopped** | A permission setting saved during each run changed the project's fingerprint, so neither result counted. The second time, the developer had clicked "always" by mistake |
| QA 3 and 4: **blocked** | Neither found a failure, but **neither could finish the scroll checks**: the demo catalog is too short, and in QA 4 the browser window couldn't be resized. The developer had agreed to rely on the automated test for the short loading state |

**The run ended as blocked, not passed.** After seeing the result, the developer chose to continue. We
still haven't checked in a browser whether the page keeps its scroll position after a category change or
Clear. The review found its three problems by reading the code. The first and third are now covered by
tests. The second is covered by a written rule.

The run also taught us about the pipeline itself:

- **The guard worked in real use.** It blocked calls from all five types of agent. The ones we looked at
  were everyday commands, such as `grep`, not attempts to go beyond a role.
- **It's too strict in one place.** It also blocks the tool agents use to send a final reply. Nothing was
  lost, because the report files carry the results. We didn't loosen it without the developer's decision.

The files describe the code as it was during the run. The final checks then changed some docs, code
comments and tests, so the fingerprints in those reports no longer match.

## 7. Mistakes we caught

| Mistake | How we found it | What changed |
|---|---|---|
| Loading the whole catalog into the cache at startup | It ran out of memory with 2 million offers | Products are cached when first read |
| Searching for a rare word took 221 ms | Measured on the large test database | Each search gets its own query plan: 15–26 ms |
| The cart was priced twice, and finished orders were loaded again | Counted the API calls | Fixed, with tests that fail without the fix |
| **"Being signed in adds no queries" was wrong** | Tested with a real sign-in. The old tests used `actingAs()`, which hides the query | Corrected the docs and added `SessionQueryBudgetTest` |
| **A vendor might never be notified** if Redis fails just after an order is saved | Reproduced by making only the queue fail. Retrying the order didn't queue the missing jobs | **Not fixed.** It's documented, along with the usual fix (a transactional outbox) |
| The dependency map had errors even though its automatic check passed | Compared it with the code by hand | Fixed. That check only compares class names, so descriptions still need a review |

## 8. Known limits

- **Missed notifications:** see §7. Fix this before sending real notifications. A retry can also notify a
  vendor twice (architecture §7.4).
- **Search:** two very common words that never appear together took about 280 ms, the slowest search we
  measured. A much larger catalog would need a search engine.
- **Scale tests:** these ran one request at a time on one computer. We haven't tested many users at once.
- **Platforms:** the full app has only been run on Linux. The PHP image also builds for ARM, but we haven't
  run the app on a Mac or on Windows.
- **Jira:** the pipeline's Jira connection hasn't been tested with a real ticket.
- **Left out on purpose:** stock, email verification, password reset and order cancellation. The reasons
  are in [decisions.md](decisions.md) under "Considered, not built".
