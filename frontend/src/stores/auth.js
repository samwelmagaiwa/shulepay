import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '@/services/api'
import { i18n } from '@/i18n'
import { TEACHING_ROLES } from '@/utils/examRoles'

export const useAuthStore = defineStore('auth', () => {
  // Read from localStorage once at init — guard against 'undefined' string
  function readLS(key) {
    const v = localStorage.getItem(key)
    return (!v || v === 'undefined' || v === 'null') ? null : v
  }

  // The token itself is in an HttpOnly cookie that scripts cannot read. What is kept here is only the
  // profile, which says that someone is signed in; the server decides whether the session is still good.
  // A token left in localStorage by an older version is still honoured until it expires (see services/api.js).
  const token = ref(readLS('shulepay_user') ? true : null)
  const user = ref((() => {
    try { return JSON.parse(readLS('shulepay_user')) } catch { return null }
  })())

  const isAuthenticated       = computed(() => !!user.value)
  const role                  = computed(() => user.value?.role ?? null)
  const permissions           = computed(() => user.value?.permissions ?? [])
  const isSuperAdmin          = computed(() => role.value === 'superadmin')
  const hasPermission         = (perm) => isSuperAdmin.value || permissions.value.includes(perm)

  // A restriction is the inverse of a grant: holding it takes something away.
  //
  // Two ways to get this wrong, both hit:
  //  - hasPermission() returns true for anything a superadmin could hold, so it
  //    would report every restriction as active.
  //  - the literal list is no safer, because effectivePermissions() returns ALL
  //    permissions for a superadmin, restrictions included. That is what greyed
  //    out the superadmin's own edit buttons.
  //
  // So superadmin is exempted explicitly here, matching the controllers, which
  // already skip the restriction check for that role. Written generically so any
  // future *_restricted permission is covered without revisiting this.
  const isRestricted          = (perm) => !isSuperAdmin.value && permissions.value.includes(perm)
  const hasMultiSchool        = computed(() => isSuperAdmin.value || hasPermission('multi_school'))
  const accessibleSchoolIds   = computed(() => user.value?.accessible_school_ids ?? null)
  const isAccountant       = computed(() => role.value === 'accountant' || role.value === 'superadmin')
  const isOwner            = computed(() => role.value === 'owner' || role.value === 'superadmin')
  const isParent           = computed(() => role.value === 'parent')
  const isTeacher          = computed(() => ['teacher', 'teacher_pri', 'teacher_sec'].includes(role.value))
  const isSubjectTeacher   = computed(() => role.value === 'teacher')
  const teaches            = computed(() => TEACHING_ROLES.includes(role.value))
  const isHeadTeacher      = computed(() => role.value === 'head_teacher')
  const isHeadmaster       = computed(() => role.value === 'headmaster')
  const isAcademicTeacher  = computed(() => role.value === 'academic_teacher')
  const isAcademicPri      = computed(() => role.value === 'academic_pri')
  const isAcademicSec      = computed(() => role.value === 'academic_sec')
  const isAcademicStaff    = computed(() => ['academic_teacher', 'academic_pri', 'academic_sec', 'headmaster'].includes(role.value))
  const isStaff            = computed(() => ['teacher', 'teacher_pri', 'teacher_sec', 'head_teacher', 'headmaster', 'academic_teacher', 'academic_pri', 'academic_sec'].includes(role.value))
  const mustChangePassword = computed(() => !!user.value?.must_change_password)

  async function login(email, password, schoolId = null) {
    const payload = { email, password }
    if (schoolId) payload.school_id = schoolId
    const res = await api.post('/auth/login', payload)

    // Backend returns { requires_2fa: true, challenge } when 2FA is enabled.
    // Relay this shape to the caller so the login component can redirect to the
    // OTP verification screen — do NOT throw; it is not an error.
    if (res.data.requires_2fa) {
      return { requires_2fa: true, challenge: res.data.challenge }
    }

    return completeSignIn(res.data)
  }

  /**
   * Second step for accounts with two-factor sign-in: exchange the challenge from login()
   * and the SMS code for a token. The answer has the same shape as a plain login.
   */
  async function verifyTwoFactor(challenge, code) {
    const res = await api.post('/2fa/verify', { challenge, code })
    return completeSignIn(res.data)
  }

  // Shared by both sign-in paths, so a 2FA sign-in leaves exactly the same state as a plain one.
  async function completeSignIn(data) {
    const { user: u } = data ?? {}

    // No token comes back in the body: the server has put it in the HttpOnly cookie.
    if (!u) throw new Error(i18n.global.t('errors.invalidToken'))

    // A token from before the cookie change is dropped; the cookie takes over.
    localStorage.removeItem('shulepay_token')
    localStorage.setItem('shulepay_user', JSON.stringify(u))

    token.value = true
    user.value = u

    // Force the login-selected school as active (override any stale localStorage value)
    // Use lazy imports to avoid circular dependencies
    const { useSchoolStore: getSchoolStore } = await import('@/stores/school')
    const schoolStore = getSchoolStore()
    if (u.school_id) schoolStore.setActive(u.school_id)

    // Set active school first, then start watcher (immediate:true fires for it)
    const { useBrandingStore: getBrandingStore } = await import('@/stores/branding')
    const brandingStore = getBrandingStore()
    brandingStore.watchSchool()   // installs once; immediate watcher fires for activeSchoolId
    schoolStore.fetchSchools()

    return { user: u }
  }

  function logout() {
    api.post('/auth/logout').catch(() => { })
    token.value = null
    user.value = null
    localStorage.removeItem('shulepay_token')
    localStorage.removeItem('shulepay_user')
  }

  async function fetchMe() {
    const res = await api.get('/auth/me')
    user.value = res.data
    localStorage.setItem('shulepay_user', JSON.stringify(res.data))
    return res.data
  }

  return {
    token, user,
    isAuthenticated, role, permissions, hasPermission, isRestricted,
    hasMultiSchool, accessibleSchoolIds,
    isAccountant, isOwner, isParent, isSuperAdmin,
    isTeacher, isHeadTeacher, isHeadmaster, isAcademicTeacher,
    isSubjectTeacher, teaches,
    isAcademicPri, isAcademicSec, isAcademicStaff, isStaff,
    mustChangePassword,
    login, verifyTwoFactor, logout, fetchMe,
  }
})
