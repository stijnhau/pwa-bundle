// Back to where the visitor was as soon as the connection returns: the service worker shows the offline
// page at the address that failed.
window.addEventListener('online', () => window.location.reload());
