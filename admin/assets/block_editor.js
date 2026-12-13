;(() => {
  let pending = null
  wp.data.subscribe(() => {
    // The editor store can be registered after this script has loaded.
    const editor = wp.data.select("core/editor")
    if (!editor) return

    if (editor.isSavingPost()) {
      if (!pending) pending = { before: editor.getCurrentPost() }
      pending.automatic = editor.isAutosavingPost()
      return
    }
    if (!pending) return
    const request = pending
    pending = null
    if (!editor.didPostSaveRequestSucceed()) return

    // Read the persisted record, never the edited slug or an autosave URL.
    const box = document.getElementById("mobilook__metabox")
    const saved = editor.getCurrentPost()
    if (!box || !saved) return
    const { id, status, link } = saved
    // An author's autosave can update the draft itself, even within the same second.
    // A revision alone leaves the saved post unchanged.
    if (request.automatic) {
      const { before } = request
      if (!before || before.id !== id || status !== "draft") return
      if (before.status !== "auto-draft") {
        const fields = ["title", "content", "excerpt", "link", "modified"]
        if (before.status !== "draft" || fields.every(key => before[key] === saved[key])) return
      }
    }
    box.dispatchEvent(new CustomEvent("mobilook:post-saved", {
      detail: { id, status, link },
    }))
  })
})()
