// Camera pictures are often 3–12 MB. A photo of up to 25 MB is accepted and made small here before the upload: the
// long side becomes at most 1600 px at high JPEG quality, which keeps a face sharp and stays well under the server's
// 2 MB. Redrawing also turns it upright and leaves out the camera's metadata.
const MAX_SOURCE_BYTES = 25 * 1024 * 1024
const MAX_UPLOAD_BYTES = 2 * 1024 * 1024
const MAX_SIDE = 1600
const TYPES = ['image/jpeg', 'image/png', 'image/webp']

/** The message to show when the file cannot be used, or '' when it can. */
export function photoProblem(file, t) {
  if (!TYPES.includes(file.type)) return t('photoUpload.wrongType')
  if (file.size > MAX_SOURCE_BYTES) return t('photoUpload.tooLarge', { size: Math.ceil(file.size / 1024 / 1024) })
  return ''
}

/** The photo ready to upload, or null when the file cannot be read as a picture. */
export async function preparePhoto(file) {
  if (!file || !TYPES.includes(file.type) || file.size > MAX_SOURCE_BYTES) return null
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
  context.imageSmoothingQuality = 'high'
  context.fillStyle = '#fff'
  context.fillRect(0, 0, canvas.width, canvas.height)
  context.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
  bitmap.close()
  for (const quality of [0.92, 0.85, 0.75]) {
    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', quality))
    if (blob && blob.size <= MAX_UPLOAD_BYTES) return new File([blob], 'photo.jpg', { type: 'image/jpeg' })
  }
  return null
}
