/** Fields a user can type over what the records hold. */
const TYPED = ['full_name', 'designation', 'unit', 'house', 'blood_group', 'emergency_name', 'emergency_phone', 'valid_until']

/** The card face with what is being typed, and the newly chosen photo, laid over it. Nothing is saved. */
export function typedFace(face, fields, photo) {
  const typed = TYPED.filter((k) => fields[k]).map((k) => [k, fields[k]])
  return { ...face, ...Object.fromEntries(typed), ...(photo ? { photo } : {}) }
}

/** data: URI of a chosen image file, or '' when there is none. */
export function readPhoto(file) {
  if (!file || !file.type.startsWith('image/')) return Promise.resolve('')
  return new Promise((resolve) => {
    const reader = new FileReader()
    reader.onload = () => resolve(reader.result)
    reader.onerror = () => resolve('')
    reader.readAsDataURL(file)
  })
}
