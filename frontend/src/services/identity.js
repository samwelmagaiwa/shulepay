import api from '@/services/api'

const multipart = { headers: { 'Content-Type': 'multipart/form-data' } }

/** Only filled-in values are sent, and a photo turns the request into multipart. */
function body(fields) {
  const entries = Object.entries(fields).filter(([, v]) => v !== null && v !== undefined)
  if (!entries.some(([, v]) => v instanceof File)) return [Object.fromEntries(entries), undefined]
  const form = new FormData()
  entries.forEach(([k, v]) => form.append(k, v))
  return [form, multipart]
}

export default {
  dashboard: () => api.get('/identity/dashboard').then((r) => r.data),
  people: (params) => api.get('/identity/people', { params }).then((r) => r.data),
  person: (id) => api.get(`/identity/people/${id}`).then((r) => r.data),
  preview: (id) => api.get(`/identity/people/${id}/preview`).then((r) => r.data),
  draft: (params) => api.get('/identity/draft', { params }).then((r) => r.data),
  candidates: (type, search) => api.get('/identity/candidates', { params: { type, search } }).then((r) => r.data.data),
  register: (fields) => api.post('/identity/people', ...body(fields)).then((r) => r.data),
  update: (id, fields) => api.post(`/identity/people/${id}`, ...body(fields)).then((r) => r.data),
  bulkRegister: (fields) => api.post('/identity/people/bulk', fields).then((r) => r.data),
  issue: (id) => api.post(`/identity/people/${id}/cards`).then((r) => r.data),
  replace: (cardId, reason) => api.post(`/identity/cards/${cardId}/replace`, { reason }).then((r) => r.data),
  act: (action, ids, note) => {
    const group = ['submit', 'activate', 'lost'].includes(action) ? 'cards' : 'approvals'
    return api.post(`/identity/${group}/${action}`, { ids, note }).then((r) => r.data)
  },
  print: (ids) => api.post('/identity/cards/print', { ids }).then((r) => r.data),
  signature: () => api.get('/identity/signature').then((r) => r.data),
  saveSignature: (file) => api.post('/identity/signature', ...body({ signature: file })).then((r) => r.data),
  deleteSignature: () => api.delete('/identity/signature').then((r) => r.data),
  templates: () => api.get('/identity/templates').then((r) => r.data.data),
  saveTemplate: (t) => (t.id ? api.put(`/identity/templates/${t.id}`, t) : api.post('/identity/templates', t)).then((r) => r.data),
  deleteTemplate: (id) => api.delete(`/identity/templates/${id}`),
  reports: () => api.get('/identity/reports').then((r) => r.data),
  audit: (params) => api.get('/identity/audit', { params }).then((r) => r.data),
  verify: (school, token) => api.get(`/id-verify/${encodeURIComponent(school)}/${encodeURIComponent(token)}`).then((r) => r.data),
}
