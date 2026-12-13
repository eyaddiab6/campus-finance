# LogRocket metrics and case study

Current instructions: [LOGROCKET_SETUP.md](LOGROCKET_SETUP.md). Actual local measurements and limitations: [PERFORMANCE_CASE_STUDY.md](PERFORMANCE_CASE_STUDY.md).

The official Milestone 2 document allows three metrics of our choice. We use API request duration, wallet checkout duration and meal-plan activation duration. The Angular services emit fixed-name events with durationMs and success/error only. Remote monitoring needs both a genuine App ID and an explicit synthetic-data-only opt-in. It is currently disabled. No dashboard, remote recording or before/after improvement is claimed.
