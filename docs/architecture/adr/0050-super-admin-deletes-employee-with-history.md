# ADR 0050: A Super Admin may delete an employee together with their history

- Status: accepted; built
- Date: 2026-12-02
- Deciders: product owner (the rule), engineering (design)

## Context

Employee records are a retained class (ADR 0004). Deleting one is only for a
registration made by mistake, and `DeleteMistakenEmployeeAction` refuses as
soon as the record has become a history: a printed or issued card, a transfer,
a transaction, a case, daily activity, performance or field work.

The owner asked (2026-12-02) that the Super Admin be able to delete an employee
whom that rule refuses. The Super Admin already held `employees.delete`; what
stopped them was the history rule, which applied to everyone.

## Decision

1. **Only the Super Admin role.** `DELETE /employees/{employee}` accepts
   `with_history`. Without the Super Admin role the request is refused (403),
   whatever permissions the caller's role holds. It is not a permission and
   cannot be granted to another role.
2. **The plain delete is unchanged.** It is tried first and refused as before.
   For a Super Admin the refusal also carries `with_history`, and only then does
   the page offer the second step, behind its own confirmation that names what
   will be lost. The reason given for the first step is kept.
3. **What is removed.** The walk follows the database's foreign keys and only
   goes downward. A row that cannot exist without the employee (a mandatory
   `employee_id`, the requester of a field work request, the accused of a
   discipline case, either side of a supervisor delegation) is deleted, with
   everything that in turn cannot exist without that row. A row with an
   optional link stays and the link is emptied: a citizen's complaint, feedback
   or tip-off, a service or cafeteria transaction, a grievance the employee
   filed or acted in. If any other mandatory column names the employee, it is
   someone else's record and the deletion is refused. The sign-in account is
   unlinked, never deleted.
4. **What still refuses.** Anything the database itself protects (a sealed or
   immutable row). The whole deletion is one transaction: it happens completely
   or not at all.
5. **Audit.** The audit entry keeps the full employee record, the reason,
   `deleted_with_history` and the number of rows removed per table.

## Consequences

- This departs from ADR 0004 for one role. The history removed is not kept
  anywhere except as counts in the audit log; it cannot be restored from the
  application, only from a database backup.
- References without a foreign key (polymorphic links, audit rows, files of
  history records in storage) are not followed and stay behind.
- A person who really worked here should still be separated by employment
  status. This path exists for records the owner decides must go.
