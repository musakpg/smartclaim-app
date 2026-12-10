// Claim drafts contain editable fields only. Files and confirmation tokens are never restored.
window.smartClaimDrafts = {
    key(userId, source = 'form') { return `smartclaim:draft:${userId}:${source}`; },
    read(userId, source = 'form') {
        try {
            const value = JSON.parse(localStorage.getItem(this.key(userId, source)) || 'null');
            if (value && value.userId === String(userId) && Date.now() - value.savedAt < 7 * 86400000) return value;
        } catch (_) {}
        return null;
    },
    save(userId, source, fields) {
        try {
            localStorage.setItem(this.key(userId, source), JSON.stringify({userId: String(userId), savedAt: Date.now(), source, fields}));
            return true;
        } catch (_) { return false; }
    },
    discard(userId, source = 'form') { try { localStorage.removeItem(this.key(userId, source)); } catch (_) {} }
};
