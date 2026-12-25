# First-response SLAs

Open **Settings → First-response SLAs** as a workspace manager or owner. Expand a department, choose the starting priority for new customer tickets, and enter target hours for the priorities you use. A blank target leaves new tickets at that priority untracked.

Each ticket gets a deadline based on its starting priority and department. Changes to department settings, ticket priority, or routing leave existing deadlines intact. The ticket appears in the receiving team's queue after a transfer. The report credits the department where the ticket opened.

- **Due soon** includes active tickets with their first reply due now or within the next hour.
- **Overdue** includes active tickets whose deadline has passed without a first reply. **Earliest reply deadline** puts those active tickets with deadlines first.
- A public agent reply at the exact deadline counts as on time. Notes and customer replies leave the first-response clock running.
- Resolved or closed tickets without a first agent reply appear as **Ended without a reply**. A customer reply that reopens a resolved ticket brings the original deadline back into the queue. A previously recorded first reply stays recorded.

Targets use continuous elapsed hours, including nights and weekends. Agents see deadlines in their profile timezone. Queue and report values are computed from stored deadlines when the page loads, so they work on hosts without cron.
