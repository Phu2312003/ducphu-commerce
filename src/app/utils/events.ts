const BOOTSTRAP_EVENT = 'app:bootstrap-refresh'

export function notifyBootstrapUpdated() {
  window.dispatchEvent(new CustomEvent(BOOTSTRAP_EVENT))
}

export function subscribeBootstrapUpdated(handler: () => void) {
  window.addEventListener(BOOTSTRAP_EVENT, handler)
  return () => window.removeEventListener(BOOTSTRAP_EVENT, handler)
}
