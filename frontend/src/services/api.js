import axios from 'axios'

const api = axios.create({
  baseURL: '/api',
  // The sign-in token lives in an HttpOnly cookie the browser sends by itself; scripts never see it.
  // X-Auth-Mode asks the server for that, and X-Requested-With is what it requires on every request that
  // changes data (a page on another site cannot add it), so it is sent on all of them.
  withCredentials: true,
  headers: {
    'Accept': 'application/json',
    'Content-Type': 'application/json',
    'X-Auth-Mode': 'cookie',
    'X-Requested-With': 'XMLHttpRequest',
  },
  transformResponse: [
    (data) => {
      if (typeof data === 'string') {
        // Strip UTF-8 BOM that XAMPP PHP outputs before parsing
        data = data.replace(/^﻿/, '')
        try { return JSON.parse(data) } catch { return data }
      }
      return data
    },
  ],
})

api.interceptors.request.use(config => {
  // Only for a session that started before the cookie change; new sign-ins never store a token here.
  const legacyToken = localStorage.getItem('shulepay_token')
  if (legacyToken && legacyToken !== 'undefined' && legacyToken !== 'null') config.headers.Authorization = `Bearer ${legacyToken}`

  // Printed receipts and statements are rendered by the server, so it has to
  // know which language the user is working in.
  config.headers['X-Lang'] = localStorage.getItem('shulepay_lang') || 'en'

  const schoolId = localStorage.getItem('active_school_id')
  if (schoolId && Number(schoolId) > 0) {
    config.headers['X-School-Id'] = schoolId
  }

  return config
})

api.interceptors.response.use(
  res => res,
  err => {
    // Only force-logout on 401 if this was an authenticated request
    if (err.response?.status === 401) {
      const hadToken = !!localStorage.getItem('shulepay_user')
      localStorage.removeItem('shulepay_token')
      localStorage.removeItem('shulepay_user')
      // Avoid redirect loop if already on login
      if (hadToken && !window.location.pathname.includes('/login')) {
        window.location.href = '/login'
      }
    }
    return Promise.reject(err)
  }
)

export default api
