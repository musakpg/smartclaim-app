const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
function browser() {
    const rows = new Map();
    const context = vm.createContext({ window: {}, localStorage: {
        getItem: key => rows.get(key) || null,
        setItem: (key, value) => rows.set(key, value),
        removeItem: key => rows.delete(key),
    }, console, setTimeout, clearTimeout });
    vm.runInContext(fs.readFileSync(path.join(root, 'public/js/claim-drafts.js'), 'utf8'), context);
    context.smartClaimDrafts = context.window.smartClaimDrafts;
    return context;
}
function widget(context) {
    const blade = fs.readFileSync(path.join(root, 'resources/views/components/chatbot-widget.blade.php'), 'utf8');
    const script = blade.slice(blade.indexOf('function chatbotWidget(config)'), blade.lastIndexOf('</script>'))
        .replace(/\{\{[\s\S]*?\}\}/g, '1');
    vm.runInContext(script, context);
    return context.chatbotWidget({ categories: ['Office Supplies'], personalVehicles: [] });
}
test('browser draft survives reload, is scoped by user and supports discard', () => {
    const context = browser();
    const drafts = context.smartClaimDrafts;
    assert.equal(drafts.save('1', 'form', { merchant: 'Example', amount: '15.50' }), true);
    assert.equal(drafts.read('1').fields.amount, '15.50');
    assert.equal(drafts.read('2'), null);
    drafts.discard('1');
    assert.equal(drafts.read('1'), null);
});
test('expired drafts are not restored', () => {
    const context = browser();
    context.localStorage.setItem('smartclaim:draft:1:form', JSON.stringify({ userId: '1', savedAt: 0, fields: {amount: 25} }));
    assert.equal(context.smartClaimDrafts.read('1'), null);
});
test('receipt summary has one primary submit action and retains other chips', () => {
    const app = widget(browser());
    const text = 'Merchant: Example\nAmount: RM 25.00\n\u26a1 Action: Proceed & Submit Claim\n\u26a1 Action: Check my budget\n\u26a1 Action: Check my budget';
    assert.equal(app.hasStructuredDetails(text), true);
    const actions = Array.from(app.getActions(text));
    assert.deepEqual(actions, ['Check my budget']);
});
test('OCR fields auto-save without opening edit modal and resume in a new widget', () => {
    const context = browser();
    const app = widget(context);
    app.openEditModal('Merchant: Example\nDate: 2026-12-11\nAmount: RM 25.00\nCategory: Office Supplies\nPurpose: Team supplies', false);
    assert.equal(app.editModalOpen, false);
    app.saveChatDraft();
    const restored = widget(context);
    restored.resumeChatDraft();
    assert.equal(restored.draftClaim.merchant_name, 'Example');
    assert.equal(restored.draftClaim.amount, '25.00');
    assert.equal(restored.editModalOpen, true);
    assert.equal(restored.selectedFile, null);
    assert.equal(restored.sessionReceiptPreview, null);
});

test('discarded chatbot draft does not reappear on the next auto-save', () => {
    const context = browser();
    const app = widget(context);
    app.userInput = 'unfinished claim';
    app.saveChatDraft();
    assert.notEqual(context.smartClaimDrafts.read('1', 'chat'), null);
    app.discardChatDraft();
    app.saveChatDraft();
    assert.equal(context.smartClaimDrafts.read('1', 'chat'), null);
});
