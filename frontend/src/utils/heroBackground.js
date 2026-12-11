const DEFAULT_OVERLAY =
  'linear-gradient(120deg, rgba(18, 40, 71, 0.9), rgba(36, 63, 107, 0.55))'

export function heroBackgroundStyle(image, overlay = DEFAULT_OVERLAY) {
  return {
    backgroundImage: image ? `${overlay}, url(${image})` : overlay,
  }
}
