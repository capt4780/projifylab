# PLA-001 lifecycle acceptance matrix

Scope: owner-only single-user WordPress installation. Archive is not a destructive
Drive or GitHub operation. Restoring an execution record never queues a new job.
A parent must be restored before its children become accessible again.

| Object kind | Lifecycle and safety contract |
|---|---|
| enterprise, project, conversation, agent | Scoped parent soft-delete and restore; descendants retained; direct access and runtime require active ancestry. |
| decision, requirement, skill, memory, automation | Scoped versioned edit/archive/restore, old records restore as a new version; sharing and automation runtime are not automatically authorized by history restore. |
| file, artifact, brand_asset, code_bundle | Scoped resource archive/restore; Drive content retained; prevent archive during unconfirmed writes; code bundle revision and consent guards. |
| task (chat, cloud, objective, objective_plan, meeting, benchmark, workflow) | Inventory with pagination; terminal history is presentation-only; explicit acknowledgement records unresolved effects without declaring success, replay or cost confirmation; known GitHub runs must finish. Archived tasks cannot retry or reconcile until restored. |
| role_benchmark | Scoped agent inventory; terminal records preserve evidence; interrupted work requires acknowledgment; no replay. |
| github_snapshot, github_build, source_candidate | Scoped history, preserve commit/provenance and build evidence. Existing exact-ref read-only reconciliation required for interrupted ref publication; mismatch or unavailable evidence remains blocked. |
| model_trial, model_route, performance_plan, customer_simulation | Scoped histories with explicit terminal-state and interruption rules; live policy cannot be hidden; restores never activate policy or call model. |
| evolution, evolution_signal, evolution_intent | Scoped target history, terminal state preserved; archived signal conditions never overwritten (new observation on change); uncertain AI intent acknowledgement under same dispatch lock. |
| proposal, release_candidate, rd_draft | Owner-only system history, reviewed/published state retained; no deployment by archive or restore. R&D queued work can be explicitly cancelled; interrupted ref must be reconciled by exact read. |
| setup_draft | Discarded draft retained, restore creates a new draft and resets AI consent; consumed draft cannot be restored as a new activation. |
| agent_knowledge | Scoped versioned notes with archive, explicit edit/restore and fresh share permission. |
| code_revision | Protected immutable verified revision under bundle; pending revision read-only reconciliation by exact Drive ID and SHA-256 or explicitly acknowledge abandoned unverified request (no remote deletion, no replay). |
| record_version | Protected immutable history under parent record; restore produces new version instead of mutating evidence. |
| memory_segment | Protected append-only Drive archive under conversation; read/checksum/rehydrate under exact scope; compact only verified segment, never hide a required segment from recovery. |
| model_observation | Protected evidence under route; owner-only paginated inspection (including retired and archived route), never delete or exclude samples from guardrail window. |

Protected evidence intentionally has no standalone destructive action; its
visibility is inherited from the scoped parent. Remote uncertainty is not declared
resolved by the archive flag. Live provider and production-hosting verification
remain separate acceptance gates.
