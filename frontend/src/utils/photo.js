// Camera pictures are often 3–12 MB. They are redrawn in the browser as a small JPEG before the upload, which also
// turns them upright and leaves out the camera's metadata. The server checks and re-encodes them again.
const MAX_SOURCE_BYTES = 25 * 1024 * 1024
const MAX_SIDE = 1200

/** The photo ready to upload, or null when the file cannot be read as a picture. */
export async function preparePhoto(file) {
  if (!file || !file.type.startsWith('image/') || file.size > MAX_SOURCE_BYTES) return null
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
