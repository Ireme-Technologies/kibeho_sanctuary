const DEFAULT_OVERLAY =
  'linear-gradient(120deg, rgba(36, 41, 19, 0.9), rgba(61, 68, 36, 0.55))'

export function heroBackgroundStyle(image, overlay = DEFAULT_OVERLAY) {
  return {
    backgroundImage: image ? `${overlay}, url(${image})` : overlay,
  }
}
