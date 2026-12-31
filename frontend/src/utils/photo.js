// A chosen photo may be 2 MB at most; the server holds the same limit. It is then redrawn as a small JPEG before the
// upload, which turns it upright and leaves out the camera's metadata.
const MAX_BYTES = 2 * 1024 * 1024
const MAX_SIDE = 1200
const TYPES = ['image/jpeg', 'image/png', 'image/webp']

/** The message to show when the file cannot be used, or '' when it can. */
export function photoProblem(file, t) {
  if (!TYPES.includes(file.type)) return t('photoUpload.wrongType')
  if (file.size > MAX_BYTES) return t('photoUpload.tooLarge', { size: (file.size / 1024 / 1024).toFixed(1) })
  return ''
}

/** The photo ready to upload, or null when the file cannot be read as a picture. */
export async function preparePhoto(file) {
  if (!file || !TYPES.includes(file.type) || file.size > MAX_BYTES) return null
  let bitmap
  try {
    bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' })
  } catch {
    return null
  }
  const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height))
  const canvas = document.createElement('canvas')
  canvas.width = Math.max(1, Math.round(bitmap.width * scale))
  canvas.height = Math.max(1, Math.round(bitmap.height * scale))
  const context = canvas.getContext('2d')
  context.fillStyle = '#fff'
  context.fillRect(0, 0, canvas.width, canvas.height)
  context.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
  bitmap.close()
  const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.85))
  return blob ? new File([blob], 'photo.jpg', { type: 'image/jpeg' }) : null
}
