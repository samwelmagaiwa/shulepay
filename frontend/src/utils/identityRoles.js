// Mirrors UserRole::identity*() on the server, which is what actually enforces access.
export const IDENTITY_VIEWERS = ['superadmin', 'owner', 'accountant', 'head_teacher', 'headmaster', 'academic_pri', 'academic_sec']
export const IDENTITY_MANAGERS = ['superadmin', 'owner', 'accountant', 'academic_pri', 'academic_sec']
export const IDENTITY_APPROVERS = ['superadmin', 'owner', 'head_teacher', 'headmaster', 'academic_pri', 'academic_sec']

export const IDENTITY_SIGNERS = ['head_teacher', 'headmaster']

export const canViewIdentity = (role) => IDENTITY_VIEWERS.includes(role)
export const canManageIdentity = (role) => IDENTITY_MANAGERS.includes(role)
export const canApproveIdentity = (role) => IDENTITY_APPROVERS.includes(role)
export const canSignIdentity = (role) => IDENTITY_SIGNERS.includes(role)

export const CATEGORIES = ['student', 'teaching', 'administrative', 'non_teaching', 'security']
export const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']

export const STATUS_PILL = {
  draft: 'xg-pill', pending_approval: 'xg-pill xg-pill--amber', approved: 'xg-pill xg-pill--blue', printed: 'xg-pill xg-pill--blue',
  active: 'xg-pill xg-pill--green', suspended: 'xg-pill xg-pill--amber', lost: 'xg-pill xg-pill--red', expired: 'xg-pill xg-pill--red',
  revoked: 'xg-pill xg-pill--red', replaced: 'xg-pill',
}
