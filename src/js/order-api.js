/**
 * anyapi-order.js
 *
 * Order Integration wizard: create, edit, toggle, delete integrations.
 */

document.addEventListener("DOMContentLoaded", function () {
  const cfg = window.anyapiOrder || {};

  // ===========================================================================
  // State
  // ===========================================================================

  const state = {
    currentStep: 1,
    integrationId: 0, // 0 = new, >0 = editing
    saving: false,
    deleting: false,

    // Step 1
    apiKeyId: "", // ak_xxx ID
    destinationType: "url",

    // Step 3
    filterMode: "basic",
    selectedFields: [],
    searchQuery: "",

    fromTemplate: false,
    templateId: "",
    slackStoredChannel: "", // first two webhook path segments of the stored webhook
    slackChannelMode: "channel", // "channel" or "webhook"
  };

  // One automatic attempt per page load. A second open would otherwise hit Slack again for a list
  // that is empty because the workspace has no public channels, not because the cache was cold.
  let slackAutoFetchTried = false;

  // ===========================================================================
  // DOM refs
  // ===========================================================================

  const wizardEl = document.getElementById("integration-wizard");
  const wizardTitle = document.getElementById("wizard-title");
  const wizardCloseBtn = document.getElementById("wizard-close-btn");
  const newBtn = document.getElementById("new-integration-btn");
  const listWrap = document.getElementById("integration-list-wrap");
  const emptyState = document.getElementById("integration-empty");
  const tbody = document.getElementById("integration-tbody");
  const integrationId = document.getElementById("integration-id");

  const stepPanels = document.querySelectorAll(".step-panel");
  const stepItems = document.querySelectorAll(".step-item");
  const progressFill = document.getElementById("progress-fill");

  const searchInput = document.getElementById("field-search");
  const searchResults = document.getElementById("search-results");
  const selectedList = document.getElementById("selected-fields-list");
  const selectedCount = document.getElementById("selected-count");
  const jsonPreview = document.getElementById("json-preview-content");
  const expertTextarea = document.getElementById("expert-json-textarea");
  const clearAllBtn = document.querySelector(".button-clear-all");
  const filterModeBtns = document.querySelectorAll(".filter-mode-btn");
  const finishBtn = document.getElementById("finish-btn");

  // ===========================================================================
  // WooCommerce field definitions
  // ===========================================================================

  const WC_FIELDS = [
    // Order
    { path: "id", label: "id", group: "Order" },
    { path: "parent_id", label: "parent_id", group: "Order" },
    { path: "number", label: "number", group: "Order" },
    { path: "order_key", label: "order_key", group: "Order" },
    { path: "status", label: "status", group: "Order" },
    { path: "currency", label: "currency", group: "Order" },
    { path: "date_created", label: "date_created", group: "Order" },
    { path: "date_modified", label: "date_modified", group: "Order" },
    { path: "discount_total", label: "discount_total", group: "Order" },
    { path: "shipping_total", label: "shipping_total", group: "Order" },
    { path: "total", label: "total", group: "Order" },
    { path: "total_tax", label: "total_tax", group: "Order" },
    { path: "customer_id", label: "customer_id", group: "Order" },
    { path: "customer_note", label: "customer_note", group: "Order" },
    { path: "payment_method", label: "payment_method", group: "Order" },
    {
      path: "payment_method_title",
      label: "payment_method_title",
      group: "Order",
    },
    { path: "transaction_id", label: "transaction_id", group: "Order" },
    { path: "date_paid", label: "date_paid", group: "Order" },
    { path: "date_completed", label: "date_completed", group: "Order" },
    { path: "cart_hash", label: "cart_hash", group: "Order" },
    { path: "created_via", label: "created_via", group: "Order" },
    // Billing
    { path: "billing.first_name", label: "first_name", group: "Billing" },
    { path: "billing.last_name", label: "last_name", group: "Billing" },
    { path: "billing.company", label: "company", group: "Billing" },
    { path: "billing.address_1", label: "address_1", group: "Billing" },
    { path: "billing.address_2", label: "address_2", group: "Billing" },
    { path: "billing.city", label: "city", group: "Billing" },
    { path: "billing.state", label: "state", group: "Billing" },
    { path: "billing.postcode", label: "postcode", group: "Billing" },
    { path: "billing.country", label: "country", group: "Billing" },
    { path: "billing.email", label: "email", group: "Billing" },
    { path: "billing.phone", label: "phone", group: "Billing" },
    // Shipping
    { path: "shipping.first_name", label: "first_name", group: "Shipping" },
    { path: "shipping.last_name", label: "last_name", group: "Shipping" },
    { path: "shipping.company", label: "company", group: "Shipping" },
    { path: "shipping.address_1", label: "address_1", group: "Shipping" },
    { path: "shipping.address_2", label: "address_2", group: "Shipping" },
    { path: "shipping.city", label: "city", group: "Shipping" },
    { path: "shipping.state", label: "state", group: "Shipping" },
    { path: "shipping.postcode", label: "postcode", group: "Shipping" },
    { path: "shipping.country", label: "country", group: "Shipping" },
    // Line Items
    { path: "line_items.id", label: "id", group: "Line Items" },
    { path: "line_items.name", label: "name", group: "Line Items" },
    { path: "line_items.product_id", label: "product_id", group: "Line Items" },
    {
      path: "line_items.variation_id",
      label: "variation_id",
      group: "Line Items",
    },
    { path: "line_items.quantity", label: "quantity", group: "Line Items" },
    { path: "line_items.subtotal", label: "subtotal", group: "Line Items" },
    { path: "line_items.total", label: "total", group: "Line Items" },
    { path: "line_items.sku", label: "sku", group: "Line Items" },
    { path: "line_items.price", label: "price", group: "Line Items" },
    // Shipping Lines
    { path: "shipping_lines.id", label: "id", group: "Shipping Lines" },
    {
      path: "shipping_lines.method_title",
      label: "method_title",
      group: "Shipping Lines",
    },
    {
      path: "shipping_lines.method_id",
      label: "method_id",
      group: "Shipping Lines",
    },
    { path: "shipping_lines.total", label: "total", group: "Shipping Lines" },
    // Refunds
    { path: "refunds.id", label: "id", group: "Refunds" },
    { path: "refunds.reason", label: "reason", group: "Refunds" },
    { path: "refunds.total", label: "total", group: "Refunds" },
    // Meta
    { path: "meta_data", label: "meta_data (all)", group: "Meta Data" },
  ];

  const GROUP_COLORS = {
    Order: "#7c3aed",
    Billing: "#0ea5e9",
    Shipping: "#10b981",
    "Line Items": "#f59e0b",
    "Shipping Lines": "#06b6d4",
    "Tax Lines": "#ef4444",
    "Fee Lines": "#8b5cf6",
    "Coupon Lines": "#ec4899",
    Refunds: "#f97316",
    "Meta Data": "#64748b",
  };

  // ===========================================================================
  // Destination panels (show/hide per destination, set by the entry point)
  // ===========================================================================

  function applyDestinationUI(type) {
    state.destinationType = type;

    const urlFields = document.getElementById("dest-url-fields");
    const emailFields = document.getElementById("dest-email-fields");
    const sheetsFields = document.getElementById("dest-sheets-fields");
    const slackFields = document.getElementById("dest-slack-fields");
    const filterUiWrap = document.getElementById("filter-ui-wrap");
    const emailBodyNote = document.getElementById("email-body-note");
    const sheetsFilterNote = document.getElementById("sheets-filter-note");
    const slackFilterNote = document.getElementById("slack-filter-note");
    const step3Desc = document.getElementById("step3-desc");

    const isEmail = type === "email";
    const isSheets = type === "sheets";
    const isSlack = type === "slack";
    const isUrl = !isEmail && !isSheets && !isSlack;

    if (urlFields) urlFields.hidden = !isUrl;
    if (emailFields) emailFields.hidden = !isEmail;
    if (sheetsFields) sheetsFields.hidden = !isSheets;
    if (slackFields) slackFields.hidden = !isSlack;
    if (filterUiWrap) filterUiWrap.hidden = !isUrl;
    if (emailBodyNote) emailBodyNote.hidden = !isEmail;
    if (sheetsFilterNote) sheetsFilterNote.hidden = !isSheets;
    if (slackFilterNote) slackFilterNote.hidden = !isSlack;
    if (step3Desc) step3Desc.hidden = !isUrl;

    // Template context only; the generic path hides both via applyContextUI.
    if (state.fromTemplate) {
      const hdrEmail = document.getElementById("tpl-header-email");
      const hdrSheets = document.getElementById("tpl-header-sheets");
      const hdrSlack = document.getElementById("tpl-header-slack");
      if (hdrEmail) hdrEmail.hidden = !isEmail;
      if (hdrSheets) hdrSheets.hidden = !isSheets;
      if (hdrSlack) hdrSlack.hidden = !isSlack;
    }

    if (!isUrl) {
      state.filterMode = "basic";
      filterModeBtns.forEach((b) =>
        b.classList.toggle("active", b.dataset.mode === "basic"),
      );
    }

    // Not connected: block step 1 only while the destination is a spreadsheet.
    const step1Next = document.querySelector(
      '.step-panel[data-step="1"] .next-step',
    );
    if (step1Next) step1Next.disabled = isSheets && !isGoogleConnected();

    clearErrors();

    // Runs only from the user opening the Slack step or loading a Slack record, never on page render:
    // no outbound request is made before the user has acted.
    // A webhook record shows no dropdown, so the list is not needed there, and spending the one
    // automatic attempt on it would leave the channel path without one.
    if (
      isSlack &&
      isSlackConnected() &&
      effectiveSlackMode() === "channel" &&
      !slackAutoFetchTried
    ) {
      const channelSelect = document.getElementById("slack-channel");
      const hasChannels =
        !!channelSelect &&
        Array.from(channelSelect.options).some((o) => o.value !== "");
      if (channelSelect && !hasChannels) {
        slackAutoFetchTried = true;
        refreshSlackChannels().then((count) => {
          if (0 === count) showSlackChannelsEmpty();
          // Only the automatic load applies the default: nothing the user did left the select empty,
          // the list simply was not there yet. A refresh the user pressed must keep an empty
          // selection they chose, so that handler deliberately does not do this.
          if (count > 0 && channelSelect.value === "") selectDefaultSlackChannel();
        });
      }
    }
  }

  function isGoogleConnected() {
    return (
      document.getElementById("dest-sheets-fields")?.dataset.googleConnected ===
      "1"
    );
  }

  function isSlackConnected() {
    return (
      document.getElementById("dest-slack-fields")?.dataset.slackConnected === "1"
    );
  }

  // The default channel is the whole point of the connect step. It can only be applied once the
  // list exists, which is not true during a reset on a site whose cache has dropped the list.
  function selectDefaultSlackChannel() {
    const slackSelect = document.getElementById("slack-channel");
    const defaultChannel =
      document.getElementById("dest-slack-fields")?.dataset.defaultChannel || "";
    if (slackSelect) {
      const hasDefault =
        defaultChannel !== "" &&
        slackSelect.querySelector(`option[value="${defaultChannel}"]`) !== null;
      slackSelect.value = hasDefault ? defaultChannel : "";
    }
  }

  // A workspace that is not connected has no channel list, so the channel path cannot be
  // reached there at all. Deciding that in one place keeps the UI, the validation, the
  // summary and the payload from disagreeing about which path the user is on.
  function effectiveSlackMode() {
    return isSlackConnected() ? state.slackChannelMode : "webhook";
  }

  function applySlackChannelMode() {
    const connected = isSlackConnected();
    const channelMode = effectiveSlackMode() === "channel";
    const show = (id, visible) => {
      const el = document.getElementById(id);
      if (el) el.hidden = !visible;
    };
    show("slack-channel-block", channelMode);
    show("slack-connect-prompt", !connected);
    show("slack-webhook-block", !channelMode);
  }

  // ===========================================================================
  // Step 1 context (generic vs template) UI toggle
  // ===========================================================================

  function applyContextUI(isTemplate) {
    document
      .querySelectorAll(".js-generic-ctx")
      .forEach((el) => (el.hidden = isTemplate));
    document
      .querySelectorAll(".js-template-ctx")
      .forEach((el) => (el.hidden = !isTemplate));
    document.querySelectorAll("[data-ph-generic]").forEach((inp) => {
      const ph = isTemplate ? inp.dataset.phTemplate : inp.dataset.phGeneric;
      if (ph != null) inp.placeholder = ph;
    });
  }

  // ===========================================================================
  // Template preset variant (Default / Custom)
  // ===========================================================================

  function applyVariant(variant) {
    const preset = (window.anyapiTplPresets || {})[state.templateId]?.[variant];
    if (!preset) return;
    const nameEl = document.getElementById("integration-name");
    const subjectEl = document.getElementById("email-subject");
    const preambleEl = document.getElementById("email-preamble");
    if (nameEl) nameEl.value = preset.name || "";
    if (subjectEl) subjectEl.value = preset.subject || "";
    if (preambleEl) preambleEl.value = preset.preamble || "";
    document
      .querySelectorAll(".action-tile")
      .forEach((t) =>
        t.classList.toggle(
          "active",
          t.dataset.action === (preset.trigger || ""),
        ),
      );
  }

  // ===========================================================================
  // Wizard open / close
  // ===========================================================================

  function openWizard(editId = 0) {
    resetWizard();
    state.integrationId = editId;

    if (integrationId) integrationId.value = editId;

    if (editId > 0) {
      wizardTitle &&
        (wizardTitle.textContent = cfg.i18n?.edit_title || "Edit Integration");
      loadIntegration(editId);
    } else {
      wizardTitle &&
        (wizardTitle.textContent = cfg.i18n?.new_title || "New Integration");
    }

    wizardEl?.classList.remove("is-hidden");
    wizardEl?.scrollIntoView({ behavior: "smooth", block: "start" });
  }

  function closeWizard() {
    wizardEl?.classList.add("is-hidden");
    resetWizard();
    window.scrollTo({ top: 0, behavior: "smooth" });
  }

  function resetWizard() {
    state.currentStep = 1;
    state.integrationId = 0;
    state.apiKeyId = "";
    state.filterMode = "basic";
    state.selectedFields = [];
    state.searchQuery = "";
    state.fromTemplate = false;
    state.templateId = "";
    state.slackStoredChannel = "";
    state.slackChannelMode = "channel";

    // Clear inputs
    [
      "integration-name",
      "api-url",
      "api-payload",
      "email-to",
      "email-subject",
      "email-preamble",
      "slack-webhook",
      "slack-message",
    ].forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.value = "";
    });
    setSlackWebhookPlaceholder("");
    syncSlackMode();

    selectDefaultSlackChannel();
    applySlackChannelMode();

    applyDestinationUI("url");
    applyContextUI(false);

    const keySelect = document.getElementById("api-key-select");
    if (keySelect) keySelect.value = "";

    if (expertTextarea) expertTextarea.value = "";

    // Reset filter mode buttons
    filterModeBtns.forEach((b) => {
      b.classList.toggle("active", b.dataset.mode === "basic");
    });

    // Reset trigger tiles
    document
      .querySelectorAll(".action-tile")
      .forEach((t) => t.classList.remove("active"));

    // Reset hidden id
    if (integrationId) integrationId.value = "0";

    renderSelectedFields();
    updateJsonPreview();
    updateFilterModeUI();
    switchStep(1);
  }

  // Open wizard buttons
  newBtn?.addEventListener("click", () => openWizard(0));
  wizardCloseBtn?.addEventListener("click", closeWizard);
  document
    .querySelectorAll(".js-open-wizard")
    .forEach((b) => b.addEventListener("click", () => openWizard(0)));

  // ===========================================================================
  // Load integration for editing (AJAX)
  // ===========================================================================

  async function loadIntegration(id) {
    const fd = new FormData();
    fd.append("action", "anyapi_load_integration");
    fd.append("nonce", cfg.nonce);
    fd.append("integration_id", id);

    try {
      const res = await fetch(cfg.ajax_url, { method: "POST", body: fd });
      const data = await res.json();
      if (data.success) {
        fillWizard(data.data.record);
      }
    } catch {
      // silently fail — wizard stays blank for re-entry
    }
  }

  /**
   * Fill wizard form from a full record (from ajaxLoad response).
   * record has: id, name, api_url, api_key_id, payload,
   *             trigger, filter_mode, selected_fields, field_order,
   *             raw_json_override
   */
  function fillWizard(record) {
    // Step 1
    const nameEl = document.getElementById("integration-name");
    const urlEl = document.getElementById("api-url");
    const payloadEl = document.getElementById("api-payload");
    const keySelect = document.getElementById("api-key-select");

    if (nameEl) nameEl.value = record.name || "";
    if (urlEl) urlEl.value = record.api_url || "";
    if (payloadEl) payloadEl.value = record.payload || "";

    if (keySelect && record.api_key_id) {
      keySelect.value = record.api_key_id;
      state.apiKeyId = record.api_key_id;
    }

    // Step 2 — select the trigger tile
    const triggerSlug = record.trigger || "";
    document.querySelectorAll(".action-tile").forEach((t) => {
      t.classList.toggle("active", t.dataset.action === triggerSlug);
    });

    // Step 3 — filter mode
    const mode = record.filter_mode || "basic";
    state.filterMode = mode;
    state.selectedFields = record.selected_fields || record.field_order || [];

    filterModeBtns.forEach((b) =>
      b.classList.toggle("active", b.dataset.mode === mode),
    );

    if (expertTextarea) {
      expertTextarea.value = record.raw_json_override || "";
    }

    updateFilterModeUI();
    renderSelectedFields();
    updateJsonPreview();

    // Destination type + email fields
    applyDestinationUI(record.destination_type || "url");
    const emailToEl = document.getElementById("email-to");
    const emailSubjectEl = document.getElementById("email-subject");
    const emailPreambleEl = document.getElementById("email-preamble");
    if (emailToEl) emailToEl.value = record.email_to || "";
    if (emailSubjectEl) emailSubjectEl.value = record.email_subject || "";
    if (emailPreambleEl) emailPreambleEl.value = record.email_preamble || "";
    syncEmailMode();

    // The stored webhook is never sent to the browser; a blank field keeps it on save.
    const slackMessageEl = document.getElementById("slack-message");
    if (slackMessageEl) slackMessageEl.value = record.slack_message || "";
    if (record.slack_channel_id) {
      state.slackChannelMode = "channel";
      // Slack already refused this channel: offering it again would hide that, so the user picks anew.
      // The empty option, not the reset default, so a save never moves the destination unnoticed.
      if (!record.slack_channel_error) {
        selectSlackChannel(
          record.slack_channel_id,
          record.slack_channel_name || "",
        );
      } else {
        const slackChannelEl = document.getElementById("slack-channel");
        if (slackChannelEl) slackChannelEl.value = "";
      }
    } else if (record.destination_type === "slack" && record.slack_seg1) {
      // A webhook record must open on the webhook path even while a workspace is connected:
      // it holds no channel id, and a dropdown defaulting to a channel would redirect it on the next save.
      state.slackChannelMode = "webhook";
      state.slackStoredChannel = [record.slack_seg1, record.slack_seg2]
        .filter(Boolean)
        .join("/");
      setSlackWebhookPlaceholder(state.slackStoredChannel);
    } else {
      state.slackChannelMode = "channel";
    }
    applySlackChannelMode();
    syncSlackMode();
  }

  /**
   * Apply a template preset to a fresh "new integration" wizard.
   * Presets come from window.anyapiTplPresets (localized; UNLOCKED templates only,
   * so a tampered ?anyapi_tpl=<locked> URL is a safe no-op).
   */
  function applyTemplatePreset(tplId, variant) {
    const preset = (window.anyapiTplPresets || {})[tplId]?.[
      variant || "default"
    ];
    if (!preset) return; // unknown or locked template → no-op

    openWizard(0); // fresh new-integration wizard (resetWizard runs inside), then override:
    state.fromTemplate = true;
    state.templateId = tplId;
    applyContextUI(true);
    applyDestinationUI(preset.destination || "email");
    applyVariant(variant || "default");
    // Recipient (#email-to) intentionally left blank — user enters their recipient.
  }

  // ===========================================================================
  // Email message mode (Preset / Custom)
  // ===========================================================================

  const emailModeBtns = document.querySelectorAll(".email-mode-btn");

  function emailPresetPreamble() {
    return window.anyapiTplPresets?.email?.default?.preamble;
  }

  // Normalise line endings so a saved CRLF body still matches the preset.
  function normaliseBody(text) {
    return String(text || "")
      .replace(/\r\n/g, "\n")
      .trim();
  }

  // The mode is not stored; derive it from the message itself.
  function syncEmailMode() {
    if (!emailModeBtns.length) return;
    const preamble = emailPresetPreamble();
    const current = document.getElementById("email-preamble")?.value;
    const isPreset =
      preamble != null && normaliseBody(current) === normaliseBody(preamble);
    emailModeBtns.forEach((b) =>
      b.classList.toggle(
        "active",
        b.dataset.variant === (isPreset ? "default" : "custom"),
      ),
    );
  }

  // A mode click owns the Intro Message only — never the name or subject.
  emailModeBtns.forEach((btn) => {
    btn.addEventListener("click", function () {
      const preambleEl = document.getElementById("email-preamble");
      if (!preambleEl) return;
      if (this.dataset.variant === "default") {
        const preamble = emailPresetPreamble();
        if (preamble == null) return;
        preambleEl.value = preamble;
      } else {
        preambleEl.value = "";
      }
      emailModeBtns.forEach((b) => b.classList.toggle("active", b === this));
    });
  });

  // ===========================================================================
  // Slack webhook + message mode (Preset / Custom)
  // ===========================================================================

  const slackModeBtns = document.querySelectorAll(".slack-mode-btn");
  const slackWebhookEl = document.getElementById("slack-webhook");
  const slackDefaultPlaceholder = slackWebhookEl?.placeholder || "";

  // Edit mode shows only host plus the first two path segments, never the stored webhook.
  function setSlackWebhookPlaceholder(channel) {
    if (!slackWebhookEl) return;
    slackWebhookEl.placeholder = channel
      ? `https://hooks.slack.com/${channel}/***`
      : slackDefaultPlaceholder;

    const isEdit = !!channel;
    const toggle = (id, show) => {
      const el = document.getElementById(id);
      if (el) el.hidden = !show;
    };
    toggle("slack-webhook-required-mark", !isEdit);
    toggle("slack-webhook-help-new", !isEdit);
    toggle("slack-webhook-help-edit", isEdit);
    const current = document.getElementById("slack-webhook-current");
    if (current) {
      current.textContent = isEdit ? `hooks.slack.com/${channel}/***` : "";
    }
  }

  // The mode is not stored; an empty message is the preset, anything else is custom.
  function syncSlackMode() {
    if (!slackModeBtns.length) return;
    const isPreset = !normaliseBody(
      document.getElementById("slack-message")?.value,
    );
    slackModeBtns.forEach((b) =>
      b.classList.toggle(
        "active",
        b.dataset.slackMode === (isPreset ? "preset" : "custom"),
      ),
    );
    const wrap = document.getElementById("slack-message-wrap");
    if (wrap) wrap.hidden = isPreset;
  }

  // Selects a channel by id, adding an option for it when the cached list lacks it so an edit keeps its destination.
  function selectSlackChannel(id, name) {
    const select = document.getElementById("slack-channel");
    if (!select) return;
    const exists = Array.from(select.options).some((o) => o.value === id);
    if (!exists) {
      const opt = document.createElement("option");
      opt.value = id;
      opt.dataset.channelName = name;
      opt.textContent = "#" + name;
      select.appendChild(opt);
    }
    select.value = id;
  }

  // No link leads back to the channel path: going back would have to decide what happens to a webhook
  // already typed, and that decision has not been made. Reopening the wizard resets the mode.
  ["slack-use-webhook", "slack-use-webhook-2"].forEach((id) => {
    document.getElementById(id)?.addEventListener("click", function (e) {
      e.preventDefault();
      state.slackChannelMode = "webhook";
      applySlackChannelMode();
      document.getElementById("slack-webhook")?.focus();
    });
  });

  const slackRefreshBtn = document.getElementById("slack-channel-refresh");
  function showSlackChannelsEmpty() {
    showError(
      "slack-channel-error",
      cfg.i18n?.slack_channels_empty ||
        "No channels loaded. Use the refresh button to load the list again.",
    );
  }

  // Both the ↻ button and the automatic first load go through here, so the two paths cannot
  // drift apart. Returns the number of channel options in the list afterwards, or -1 when the
  // request failed, so a caller can tell "could not reach Slack" from "Slack has nothing to offer".
  async function refreshSlackChannels() {
    const select = document.getElementById("slack-channel");
    if (!select) return -1;
    showError("slack-channel-error", "");

    const fd = new FormData();
    fd.append("action", "anyapi_slack_wizard_channels");
    fd.append("nonce", cfg.nonce);

    try {
      const res = await fetch(cfg.ajax_url, { method: "POST", body: fd });
      const data = await res.json();
      if (!data.success) {
        throw new Error(data.data?.message || "");
      }
      const keep = select.value;
      const keepName = select.selectedOptions[0]?.dataset.channelName || "";
      // The server-rendered empty option stays first so a reset always has an empty value to land on.
      Array.from(select.options).forEach((o) => {
        if (o.value !== "") o.remove();
      });
      (data.data.channels || []).forEach((ch) => {
        const opt = document.createElement("option");
        opt.value = ch.id;
        opt.dataset.channelName = ch.name;
        opt.textContent = "#" + ch.name;
        select.appendChild(opt);
      });
      // A record's own channel may be missing from the new list (archived, made private, past the page cap);
      // it is re-inserted so the refresh never silently drops the destination the record already uses.
      if (keep !== "" && !Array.from(select.options).some((o) => o.value === keep)) {
        const kept = document.createElement("option");
        kept.value = keep;
        kept.dataset.channelName = keepName;
        kept.textContent = "#" + keepName;
        select.appendChild(kept);
      }
      select.value = keep;
      if (select.value !== keep) select.value = "";
      return Array.from(select.options).filter((o) => o.value !== "").length;
    } catch (err) {
      showError(
        "slack-channel-error",
        err?.message ||
          cfg.i18n?.slack_channels_failed ||
          "The channel list could not be loaded. Please try again in a minute.",
      );
      return -1;
    }
  }

  slackRefreshBtn?.addEventListener("click", async function () {
    slackRefreshBtn.disabled = true;
    try {
      if (0 === (await refreshSlackChannels())) showSlackChannelsEmpty();
    } finally {
      slackRefreshBtn.disabled = false;
    }
  });

  // A mode click owns the message field only — never the name or the webhook.
  slackModeBtns.forEach((btn) => {
    btn.addEventListener("click", function () {
      const messageEl = document.getElementById("slack-message");
      if (!messageEl) return;
      if (this.dataset.slackMode === "preset") messageEl.value = "";
      slackModeBtns.forEach((b) => b.classList.toggle("active", b === this));
      const wrap = document.getElementById("slack-message-wrap");
      if (wrap) wrap.hidden = this.dataset.slackMode === "preset";
      if (this.dataset.slackMode === "custom") messageEl.focus();
    });
  });

  // ===========================================================================
  // Step navigation
  // ===========================================================================

  function switchStep(step) {
    stepPanels.forEach((p) => p.classList.remove("active"));
    stepItems.forEach((i) => i.classList.remove("active"));

    document
      .querySelector(`.step-panel[data-step="${step}"]`)
      ?.classList.add("active");
    document
      .querySelector(`.step-item[data-step="${step}"]`)
      ?.classList.add("active");
    state.currentStep = step;

    if (progressFill) {
      progressFill.style.width = `${((step - 1) / 3) * 100}%`;
    }

    stepItems.forEach((item) => {
      item.classList.toggle("complete", parseInt(item.dataset.step) < step);
    });

    if (step === 4) renderSummary();
    wizardEl?.scrollIntoView({ behavior: "smooth", block: "start" });
  }

  document.querySelectorAll(".next-step").forEach((btn) => {
    btn.addEventListener("click", function () {
      if (validateStep(state.currentStep))
        switchStep(parseInt(this.dataset.next));
    });
  });

  document.querySelectorAll(".prev-step").forEach((btn) => {
    btn.addEventListener("click", function () {
      switchStep(parseInt(this.dataset.prev));
    });
  });

  // ===========================================================================
  // Validation
  // ===========================================================================

  function clearErrors() {
    document
      .querySelectorAll(".error-message")
      .forEach((e) => (e.textContent = ""));
  }

  function showError(id, msg) {
    const el = document.getElementById(id);
    if (el) el.textContent = msg;
  }

  function validateStep(step) {
    clearErrors();

    if (step === 1 && state.destinationType === "sheets") {
      return isGoogleConnected();
    }

    if (step === 1 && state.destinationType === "slack") {
      if (effectiveSlackMode() === "channel") {
        if (!document.getElementById("slack-channel")?.value) {
          showError(
            "slack-channel-error",
            cfg.i18n?.slack_channel_required || "Choose a Slack channel.",
          );
          return false;
        }
        return true;
      }
      const webhook = (
        document.getElementById("slack-webhook")?.value || ""
      ).trim();
      if (!webhook) {
        if (state.slackStoredChannel) return true;
        showError(
          "slack-webhook-error",
          cfg.i18n?.slack_webhook_required || "Enter the Slack webhook URL.",
        );
        return false;
      }
      // Keep in step with the Slack webhook check in OrderIntegrationHandler::ajaxSave.
      let host = "";
      let scheme = "";
      try {
        const parsed = new URL(webhook);
        host = parsed.hostname.toLowerCase();
        scheme = parsed.protocol.toLowerCase();
      } catch {
        host = "";
      }
      if (scheme !== "https:" || host !== "hooks.slack.com") {
        showError(
          "slack-webhook-error",
          cfg.i18n?.slack_webhook_invalid ||
            "That is not a Slack webhook URL. It should start with https://hooks.slack.com/",
        );
        return false;
      }
      return true;
    }

    if (step === 1 && state.destinationType === "email") {
      const emailTo = (document.getElementById("email-to")?.value || "").trim();
      const emailSubject = (
        document.getElementById("email-subject")?.value || ""
      ).trim();

      if (!emailTo) {
        showError(
          "email-to-error",
          cfg.i18n?.email_to_required || "Recipient email is required.",
        );
        return false;
      }
      const testEmail = emailTo.replace(/\{\{order_id\}\}/g, "1");
      if (!/^\S+@\S+\.\S+$/.test(testEmail)) {
        showError(
          "email-to-error",
          cfg.i18n?.email_to_invalid || "Enter a valid email address.",
        );
        return false;
      }
      if (!emailSubject) {
        showError(
          "email-subject-error",
          cfg.i18n?.email_subject_required || "Subject is required.",
        );
        return false;
      }
      return true;
    }

    if (step === 1) {
      const url = (document.getElementById("api-url")?.value || "").trim();
      const keyId = (
        document.getElementById("api-key-select")?.value || ""
      ).trim();
      const payload = (
        document.getElementById("api-payload")?.value || ""
      ).trim();

      if (!url) {
        showError(
          "url-error",
          cfg.i18n?.url_required || "API URL is required.",
        );
        return false;
      }
      try {
        const u = new URL(url);
        if (u.protocol !== "https:") throw new Error();
      } catch {
        showError(
          "url-error",
          cfg.i18n?.url_invalid || "URL must be a valid https:// address.",
        );
        return false;
      }
      if (!keyId) {
        showError(
          "key-error",
          cfg.i18n?.key_required || "Please select an API Key.",
        );
        return false;
      }
      // Payload is optional; validate JSON only when present.
      if (payload) {
        try {
          JSON.parse(payload);
        } catch {
          showError(
            "payload-error",
            cfg.i18n?.payload_invalid || "Invalid JSON payload format.",
          );
          return false;
        }
      }
    }

    if (step === 2) {
      if (!document.querySelector(".action-tile.active")) {
        showError(
          "action-error",
          cfg.i18n?.trigger_required || "Please select a trigger action.",
        );
        return false;
      }
    }

    if (step === 3) {
      if (["email", "sheets", "slack"].includes(state.destinationType))
        return true;
      if (state.filterMode === "expert" && expertTextarea?.value.trim()) {
        try {
          JSON.parse(expertTextarea.value.trim());
        } catch {
          showError(
            "expert-error",
            "Raw JSON is not valid. Please fix before continuing.",
          );
          return false;
        }
      }
    }

    return true;
  }

  // ===========================================================================
  // Action Tiles (Step 2) — plan gate
  // ===========================================================================

  document.querySelectorAll(".action-tile").forEach((tile) => {
    tile.addEventListener("click", function () {
      if (this.dataset.locked === "1") {
        openUpgradeModal("trigger");
        return;
      }
      document
        .querySelectorAll(".action-tile")
        .forEach((t) => t.classList.remove("active"));
      this.classList.add("active");
    });
    // Keyboard support
    tile.addEventListener("keydown", (e) => {
      if (e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        tile.click();
      }
    });
  });

  // ===========================================================================
  // Filter Mode (Step 3) — plan gate
  // ===========================================================================

  filterModeBtns?.forEach((btn) => {
    btn.addEventListener("click", function () {
      if (this.dataset.locked === "1") {
        openUpgradeModal("json_filter");
        return;
      }
      filterModeBtns.forEach((b) => b.classList.remove("active"));
      this.classList.add("active");
      state.filterMode = this.dataset.mode;
      updateFilterModeUI();
      updateJsonPreview();
    });
  });

  // Live-update the payload hint as the user types.
  document
    .getElementById("api-payload")
    ?.addEventListener("input", updatePayloadHint);

  // Update the Step 1 payload hint based on filter mode + content.
  function updatePayloadHint() {
    const hintEl = document.getElementById("payload-hint");
    if (!hintEl) return;
    const payload = (
      document.getElementById("api-payload")?.value || ""
    ).trim();
    let msg;
    if (state.filterMode === "advanced" || state.filterMode === "expert") {
      msg =
        cfg.i18n?.payload_hint_filter ||
        "Payload is controlled by your Step 3 filter settings.";
    } else if (payload === "") {
      msg =
        cfg.i18n?.payload_hint_empty ||
        "Leave empty to send the full WooCommerce order data.";
    } else {
      msg =
        cfg.i18n?.payload_hint_static ||
        "This static JSON will be sent exactly as written. {{variables}} are not supported in Basic mode.";
    }
    hintEl.textContent = msg;
  }

  function updateFilterModeUI() {
    const basic = document.getElementById("mode-basic");
    const advanced = document.getElementById("mode-advanced");
    const expert = document.getElementById("mode-expert");
    if (basic)
      basic.style.display = state.filterMode === "basic" ? "block" : "none";
    if (advanced)
      advanced.style.display =
        state.filterMode === "advanced" || state.filterMode === "expert"
          ? "block"
          : "none";
    if (expert)
      expert.style.display = state.filterMode === "expert" ? "block" : "none";
    updatePayloadHint();
  }

  // ===========================================================================
  // api-key-select change → update state.apiKeyId
  // ===========================================================================

  document
    .getElementById("api-key-select")
    ?.addEventListener("change", function () {
      state.apiKeyId = this.value; // ak_xxx or ""
    });

  // ===========================================================================
  // Step 3: Field search & selection
  // ===========================================================================

  function getFilteredFields(query) {
    if (!query) return [];
    const q = query.toLowerCase();
    return WC_FIELDS.filter(
      (f) =>
        f.path.toLowerCase().includes(q) ||
        f.label.toLowerCase().includes(q) ||
        f.group.toLowerCase().includes(q),
    ).slice(0, 12);
  }

  function renderSearchResults(query) {
    if (!searchResults) return;
    if (!query) {
      searchResults.innerHTML = "";
      searchResults.style.display = "none";
      return;
    }

    const results = getFilteredFields(query);
    if (results.length === 0) {
      searchResults.innerHTML =
        '<div class="search-no-results">No fields found</div>';
      searchResults.style.display = "block";
      return;
    }

    searchResults.innerHTML = results
      .map((f) => {
        const isSelected = state.selectedFields.includes(f.path);
        const color = GROUP_COLORS[f.group] || "#64748b";
        return `<button class="search-result-item ${isSelected ? "is-selected" : ""}"
                data-path="${f.path}" type="button">
        <span class="result-path">${highlightMatch(f.path, query)}</span>
        <span class="result-group" style="background:${color}20;color:${color}">${f.group}</span>
        ${isSelected ? '<span class="result-check">✓</span>' : '<span class="result-add">+</span>'}
      </button>`;
      })
      .join("");

    searchResults.style.display = "block";
    searchResults
      .querySelectorAll(".search-result-item:not(.is-selected)")
      .forEach((item) => {
        item.addEventListener("click", () => {
          addField(item.dataset.path);
          renderSearchResults(state.searchQuery);
        });
      });
  }

  function highlightMatch(text, query) {
    const idx = text.toLowerCase().indexOf(query.toLowerCase());
    if (idx === -1) return text;
    return (
      text.slice(0, idx) +
      `<mark>${text.slice(idx, idx + query.length)}</mark>` +
      text.slice(idx + query.length)
    );
  }

  function addField(path) {
    if (state.selectedFields.includes(path)) return;
    state.selectedFields.push(path);
    renderSelectedFields();
    updateJsonPreview();
  }

  function removeField(path) {
    state.selectedFields = state.selectedFields.filter((f) => f !== path);
    renderSelectedFields();
    updateJsonPreview();
    if (state.searchQuery) renderSearchResults(state.searchQuery);
  }

  function renderSelectedFields() {
    if (!selectedList) return;
    if (selectedCount) selectedCount.textContent = state.selectedFields.length;

    if (state.selectedFields.length === 0) {
      selectedList.innerHTML =
        '<p class="no-fields-hint">Search for fields above and click to add them here.</p>';
      return;
    }

    const ARRAY_GROUPS = [
      "line_items",
      "tax_lines",
      "shipping_lines",
      "fee_lines",
      "coupon_lines",
      "refunds",
    ];

    selectedList.innerHTML = state.selectedFields
      .map((path, index) => {
        const fieldDef = WC_FIELDS.find((f) => f.path === path);
        const group = fieldDef?.group || "";
        const color = GROUP_COLORS[group] || "#64748b";
        const isArray = ARRAY_GROUPS.some((g) => path.startsWith(g + "."));
        return `<div class="selected-field${isArray ? " is-array" : ""}" draggable="true"
                   data-field="${path}" data-index="${index}">
        <span class="drag-handle">⠿</span>
        <span class="field-path">${path}</span>
        ${group ? `<span class="field-group-badge" style="background:${color}20;color:${color}">${group}</span>` : ""}
        <button class="remove-field" data-path="${path}" title="Remove" type="button">×</button>
      </div>`;
      })
      .join("");

    selectedList.querySelectorAll(".remove-field").forEach((btn) => {
      btn.addEventListener("click", () => removeField(btn.dataset.path));
    });
    initDragAndDrop();
  }

  function initDragAndDrop() {
    if (!selectedList) return;
    let dragSrc = null;
    selectedList.querySelectorAll(".selected-field").forEach((item) => {
      item.addEventListener("dragstart", (e) => {
        dragSrc = item;
        item.classList.add("dragging");
        e.dataTransfer.effectAllowed = "move";
      });
      item.addEventListener("dragend", () => {
        item.classList.remove("dragging");
        selectedList
          .querySelectorAll(".selected-field")
          .forEach((i) => i.classList.remove("drag-over"));
        state.selectedFields = Array.from(
          selectedList.querySelectorAll(".selected-field"),
        ).map((el) => el.dataset.field);
        updateJsonPreview();
      });
      item.addEventListener("dragover", (e) => {
        e.preventDefault();
        e.dataTransfer.dropEffect = "move";
        selectedList
          .querySelectorAll(".selected-field")
          .forEach((i) => i.classList.remove("drag-over"));
        if (item !== dragSrc) item.classList.add("drag-over");
      });
      item.addEventListener("drop", (e) => {
        e.preventDefault();
        if (dragSrc && dragSrc !== item) {
          const all = Array.from(
            selectedList.querySelectorAll(".selected-field"),
          );
          all.indexOf(dragSrc) < all.indexOf(item)
            ? item.after(dragSrc)
            : item.before(dragSrc);
        }
      });
    });
  }

  // JSON preview
  function buildJsonStructure(fields) {
    const ARRAY_GROUPS = [
      "line_items",
      "tax_lines",
      "shipping_lines",
      "fee_lines",
      "coupon_lines",
      "refunds",
    ];
    const result = {};
    fields.forEach((path) => {
      const parts = path.split(".");
      let cur = result;
      parts.forEach((part, idx) => {
        const isLast = idx === parts.length - 1;
        const isArray = ARRAY_GROUPS.includes(part) && !isLast;
        if (isArray) {
          if (!cur[part]) cur[part] = [{}];
          cur = cur[part][0];
        } else if (isLast) {
          cur[part] = "";
        } else {
          if (!cur[part]) cur[part] = {};
          cur = cur[part];
        }
      });
    });
    return result;
  }

  function updateJsonPreview() {
    if (!jsonPreview) return;
    if (state.filterMode === "expert" && expertTextarea?.value.trim()) {
      try {
        jsonPreview.textContent = JSON.stringify(
          JSON.parse(expertTextarea.value.trim()),
          null,
          2,
        );
      } catch {
        jsonPreview.textContent = expertTextarea.value;
      }
      return;
    }
    if (state.selectedFields.length === 0) {
      jsonPreview.textContent = "// No fields selected yet";
      return;
    }
    jsonPreview.textContent = JSON.stringify(
      buildJsonStructure(state.selectedFields),
      null,
      2,
    );
  }

  expertTextarea?.addEventListener("input", updateJsonPreview);
  clearAllBtn?.addEventListener("click", () => {
    state.selectedFields = [];
    renderSelectedFields();
    updateJsonPreview();
    if (state.searchQuery) renderSearchResults(state.searchQuery);
  });

  if (searchInput) {
    searchInput.addEventListener("input", function () {
      state.searchQuery = this.value.trim();
      renderSearchResults(state.searchQuery);
    });
    searchInput.addEventListener("focus", () => {
      if (state.searchQuery) renderSearchResults(state.searchQuery);
    });
    document.addEventListener("click", (e) => {
      if (
        !searchInput.contains(e.target) &&
        !searchResults?.contains(e.target)
      ) {
        if (searchResults) searchResults.style.display = "none";
      }
    });
  }

  // ===========================================================================
  // Step 4: Summary
  // ===========================================================================

  function renderSummary() {
    const trigger =
      document.querySelector(".action-tile.active h3")?.textContent || "—";

    const set = (id, val) => {
      const el = document.getElementById(id);
      if (el) el.textContent = val;
    };
    const show = (id, visible) => {
      const el = document.getElementById(id);
      if (el) el.hidden = !visible;
    };

    set(
      "summary-name",
      document.getElementById("integration-name")?.value || "—",
    );
    set("summary-trigger", trigger);

    const isEmail = state.destinationType === "email";
    const isSheets = state.destinationType === "sheets";
    const isSlack = state.destinationType === "slack";
    const isUrl = !isEmail && !isSheets && !isSlack;

    ["summary-url", "summary-key", "summary-mode", "summary-fields"].forEach(
      (id) => {
        const card = document.getElementById(id)?.closest(".summary-card");
        if (card) card.hidden = !isUrl;
      },
    );
    show("summary-to-card", isEmail);
    show("summary-subject-card", isEmail);
    show("summary-sheet-card", isSheets);
    show("summary-columns-card", isSheets);
    show("summary-channel-card", isSlack);
    show("summary-message-card", isSlack);

    if (isEmail) {
      set("summary-to", document.getElementById("email-to")?.value || "—");
      set(
        "summary-subject",
        document.getElementById("email-subject")?.value || "—",
      );
    } else if (isSlack && effectiveSlackMode() === "channel") {
      const picked = document.getElementById("slack-channel");
      const pickedName =
        picked?.selectedOptions[0]?.dataset.channelName || "";
      set("summary-channel", pickedName ? "#" + pickedName : "—");
      set("summary-channel-sub", "");
      const isCustom =
        document.querySelector(".slack-mode-btn.active")?.dataset.slackMode ===
        "custom";
      set(
        "summary-message",
        isCustom
          ? listText("slack_msg_custom", "Custom message")
          : listText("slack_msg_preset", "Order summary card"),
      );
      set(
        "summary-message-sub",
        isCustom
          ? ""
          : listText(
              "slack_msg_sub",
              "Order · Customer · Items · Total · Status",
            ),
      );
    } else if (isSlack) {
      // Host plus the first two path segments only; the rest of the webhook is a credential.
      const typed = (
        document.getElementById("slack-webhook")?.value || ""
      ).trim();
      let channel = state.slackStoredChannel || "";
      if (typed) {
        try {
          channel = new URL(typed).pathname
            .split("/")
            .filter(Boolean)
            .slice(0, 2)
            .join("/");
        } catch {
          channel = "";
        }
      }
      const segs = channel.split("/").filter(Boolean).join(" / ");
      set("summary-channel", "hooks.slack.com");
      set(
        "summary-channel-sub",
        segs
          ? listText(
              "slack_channel_sub",
              "%s · the channel this webhook posts to",
            ).replace("%s", segs)
          : "",
      );
      const isCustom =
        document.querySelector(".slack-mode-btn.active")?.dataset.slackMode ===
        "custom";
      set(
        "summary-message",
        isCustom
          ? listText("slack_msg_custom", "Custom message")
          : listText("slack_msg_preset", "Order summary card"),
      );
      set(
        "summary-message-sub",
        isCustom
          ? ""
          : listText(
              "slack_msg_sub",
              "Order · Customer · Items · Total · Status",
            ),
      );
    } else if (isSheets) {
      const panel = document.getElementById("dest-sheets-fields");
      const sheetEl = document.getElementById("summary-sheet");
      const sheetUrl = panel?.dataset.sheetUrl || "";
      if (sheetEl) {
        sheetEl.textContent = "";
        if (sheetUrl) {
          const link = document.createElement("a");
          link.href = sheetUrl;
          link.target = "_blank";
          link.rel = "noopener noreferrer";
          link.textContent = panel.dataset.sheetName || sheetUrl;
          sheetEl.appendChild(link);
        } else {
          sheetEl.textContent = panel?.dataset.sheetPending || "—";
        }
      }
      set("summary-columns", panel?.dataset.columns || "—");
    } else {
      const keyId = document.getElementById("api-key-select")?.value || "";
      const keyName = getKeyName(keyId);
      const mode =
        state.filterMode.charAt(0).toUpperCase() + state.filterMode.slice(1);
      const fields =
        state.filterMode === "basic"
          ? "All Fields"
          : state.selectedFields.length + " fields selected";

      set("summary-url", document.getElementById("api-url")?.value || "—");
      set("summary-key", keyName || keyId || "—");
      set("summary-mode", mode);
      set("summary-fields", fields);
    }
  }

  function getKeyName(akId) {
    if (!akId || !cfg.api_keys) return "";
    const k = cfg.api_keys.find((k) => k.id === akId);
    return k ? k.name : akId;
  }

  function getKeyType(akId) {
    if (!akId || !cfg.api_keys) return "";
    return cfg.api_keys.find((k) => k.id === akId)?.type || "";
  }

  // ===========================================================================
  // Save (Finish button)
  // ===========================================================================

  finishBtn?.addEventListener("click", async function () {
    if (state.saving) return;
    state.saving = true;
    this.disabled = true;
    this.textContent = cfg.i18n?.saving || "Saving…";

    const keyId = document.getElementById("api-key-select")?.value || "";

    const fd = new FormData();
    fd.append("action", "anyapi_save_integration");
    fd.append("nonce", cfg.nonce);
    fd.append(
      "integration_id",
      document.getElementById("integration-id")?.value || "0",
    );
    fd.append("name", document.getElementById("integration-name")?.value || "");
    fd.append("api_url", document.getElementById("api-url")?.value || "");
    fd.append("api_key_id", keyId);
    fd.append("payload", document.getElementById("api-payload")?.value || "");
    fd.append(
      "trigger",
      document.querySelector(".action-tile.active")?.dataset.action || "",
    );
    fd.append("http_method", "POST");
    fd.append("headers", "[]");
    fd.append("filter_mode", state.filterMode);
    fd.append("selected_fields", JSON.stringify(state.selectedFields));
    fd.append("field_order", JSON.stringify(state.selectedFields));
    fd.append("raw_json_override", expertTextarea?.value || "");
    fd.append("destination_type", state.destinationType);
    fd.append("email_to", document.getElementById("email-to")?.value || "");
    fd.append(
      "email_subject",
      document.getElementById("email-subject")?.value || "",
    );
    fd.append(
      "email_preamble",
      document.getElementById("email-preamble")?.value || "",
    );
    const onChannelPath =
      state.destinationType === "slack" && effectiveSlackMode() === "channel";
    const pickedOption = onChannelPath
      ? document.getElementById("slack-channel")?.selectedOptions[0]
      : null;
    fd.append(
      "slack_webhook",
      onChannelPath ? "" : document.getElementById("slack-webhook")?.value || "",
    );
    fd.append("slack_channel_id", pickedOption?.value || "");
    fd.append("slack_channel_name", pickedOption?.dataset.channelName || "");
    fd.append(
      "slack_message",
      document.getElementById("slack-message")?.value || "",
    );
    fd.append("created_via", state.fromTemplate ? "template" : "manual");

    try {
      const res = await fetch(cfg.ajax_url, { method: "POST", body: fd });
      const data = await res.json();

      if (data.success) {
        const record = data.data.record;
        state.integrationId = record.id;
        upsertRow(record);
        applyPaused(data.data.paused);
        showSaveStatus(
          "success",
          cfg.i18n?.save_success || "Integration saved!",
        );
        setTimeout(() => {
          if (state.fromTemplate && cfg.order_api_url) {
            window.location.href = cfg.order_api_url;
          } else {
            closeWizard();
          }
        }, 1800);
      } else {
        if (data.data?.gate) {
          openUpgradeModal(data.data.gate, data.data.message);
        } else {
          showSaveStatus("error", data.data?.message || cfg.i18n?.save_error);
        }
      }
    } catch {
      showSaveStatus("error", cfg.i18n?.save_error || "Save failed.");
    } finally {
      state.saving = false;
      this.disabled = false;
      this.textContent = "💾 " + (cfg.i18n?.save_btn || "Save & Finish");
    }
  });

  function showSaveStatus(type, msg) {
    const el = document.getElementById("save-status");
    if (!el) return;
    el.textContent = msg;
    el.className = `save-status save-status--${type}`;
    el.style.display = "block";
    if (type === "success") setTimeout(() => (el.style.display = "none"), 3000);
  }

  // ===========================================================================
  // Integration list: toggle / edit / delete
  // ===========================================================================

  // Toggle active/inactive
  tbody?.addEventListener("change", async function (e) {
    const input = e.target.closest(".js-toggle-integration");
    if (!input) return;

    const id = input.dataset.id;
    const active = input.checked;
    const fd = new FormData();
    fd.append("action", "anyapi_toggle_integration");
    fd.append("nonce", cfg.nonce);
    fd.append("integration_id", id);
    fd.append("active", active ? "1" : "0");

    try {
      const res = await fetch(cfg.ajax_url, { method: "POST", body: fd });
      const data = await res.json();
      if (data.success) {
        const row = tbody.querySelector(`tr[data-id="${id}"]`);
        row?.classList.toggle("is-inactive", !active);
        applyPaused(data.data?.paused);
      } else {
        input.checked = !active; // revert
      }
    } catch {
      input.checked = !active;
    }
  });

  // Edit button (main row, Actions column)
  tbody?.addEventListener("click", function (e) {
    const editBtn = e.target.closest(".js-edit-integration");
    if (editBtn) {
      openWizard(parseInt(editBtn.dataset.id));
    }
  });

  // Expand / collapse detail row
  tbody?.addEventListener("click", function (e) {
    const expandBtn = e.target.closest(".js-expand-row");
    if (!expandBtn) return;

    const id = expandBtn.dataset.id;
    const detailRow = document.getElementById(`oi-detail-${id}`);
    const expanded = expandBtn.getAttribute("aria-expanded") === "true";

    // Collapse all others
    tbody
      .querySelectorAll('.js-expand-row[aria-expanded="true"]')
      .forEach((btn) => {
        if (btn !== expandBtn) {
          btn.setAttribute("aria-expanded", "false");
          btn.textContent = "▶";
          document
            .getElementById(`oi-detail-${btn.dataset.id}`)
            ?.classList.remove("is-open");
        }
      });

    expandBtn.setAttribute("aria-expanded", expanded ? "false" : "true");
    expandBtn.textContent = expanded ? "▶" : "▼";
    detailRow?.classList.toggle("is-open", !expanded);
  });

  // Delete button
  tbody?.addEventListener("click", async function (e) {
    const delBtn = e.target.closest(".js-delete-integration");
    if (!delBtn) return;

    if (!confirm(cfg.i18n?.delete_confirm || "Delete this integration?"))
      return;

    const id = delBtn.dataset.id;
    const fd = new FormData();
    fd.append("action", "anyapi_delete_integration");
    fd.append("nonce", cfg.nonce);
    fd.append("integration_id", id);

    try {
      const res = await fetch(cfg.ajax_url, { method: "POST", body: fd });
      const data = await res.json();
      if (data.success) {
        removeRow(id);
        applyPaused(data.data?.paused);
      }
    } catch {
      /* silent */
    }
  });

  // ===========================================================================
  // List DOM helpers
  // ===========================================================================

  // ── List row helpers (server data from cfg.list) ──────────────────────────

  function listText(key, fallback) {
    return cfg.i18n?.[key] || fallback;
  }

  function triggerLabel(slug) {
    return cfg.list?.trigger_labels?.[slug] || slug;
  }

  function triggerDetail(slug) {
    const desc = cfg.list?.trigger_descs?.[slug] || "";
    return desc ? `${triggerLabel(slug)} — ${desc}` : triggerLabel(slug);
  }

  function sheetEndpointHtml() {
    const title = escHtml(cfg.list?.sheet_title || "");
    const url = cfg.list?.sheet_url || "";
    return url
      ? `<a href="${escHtml(url)}" target="_blank" rel="noopener noreferrer">${title} ↗</a>`
      : title;
  }

  function sheetDetailHtml() {
    const url = cfg.list?.sheet_url || "";
    const open = url
      ? ` · <a href="${escHtml(url)}" target="_blank" rel="noopener noreferrer">${escHtml(listText("list_open", "Open"))} ↗</a>`
      : "";
    return `
        <div class="oi-detail-item">
          <span class="oi-detail-item__label">${escHtml(listText("list_sheet_label", "Spreadsheet"))}</span>
          <span class="oi-detail-item__value">${escHtml(cfg.list?.sheet_title || "")} · ${escHtml(listText("list_tab", "tab"))} "${escHtml(cfg.list?.tab_title || "")}"${open}</span>
        </div>
        <div class="oi-detail-item oi-detail-full">
          <span class="oi-detail-item__label">${escHtml(listText("list_columns_label", "Columns"))}</span>
          <span class="oi-detail-item__value">${escHtml((cfg.list?.columns || []).join(", "))}</span>
        </div>`;
  }

  function slackDetailHtml(record) {
    const segs = [record.slack_seg1, record.slack_seg2]
      .filter(Boolean)
      .join(" / ");
    const channel = "hooks.slack.com" + (segs ? ` · ${segs}` : "");
    const message = record.slack_custom
      ? listText("slack_msg_custom", "Custom message")
      : listText("slack_msg_preset", "Order summary card");
    return `
        <div class="oi-detail-item">
          <span class="oi-detail-item__label">${escHtml(listText("list_channel", "Channel"))}</span>
          <span class="oi-detail-item__value">${escHtml(channel)}</span>
        </div>
        <div class="oi-detail-item">
          <span class="oi-detail-item__label">${escHtml(listText("list_message", "Message"))}</span>
          <span class="oi-detail-item__value">${escHtml(message)}</span>
        </div>`;
  }

  // ── Over-limit (paused) rows ──────────────────────────────────────────────

  let paused = {
    ids: (cfg.paused?.ids || []).map(Number),
    types: cfg.paused?.types || {},
    copy: cfg.paused?.copy || {},
    notices: cfg.paused?.notices || {},
    reasons: cfg.paused?.reasons || {},
  };
  const noticesEl = document.getElementById("oi-notices");

  function isPaused(id) {
    return paused.ids.includes(Number(id));
  }

  // A per-integration reason takes precedence over the type's quota copy, as on the server.
  function pausedBadgeHtml(id) {
    const badge = paused.reasons?.[id]?.badge ?? paused.copy.badge;
    return `<span class="oi-paused-badge">${escHtml(badge)}</span>`;
  }

  function pausedDetailHtml(id) {
    const reason = paused.reasons?.[id];
    const row = paused.copy.type?.[paused.types[id]] || {};
    const why = reason?.why_body ?? row.why_body;
    const run = reason?.run_body ?? row.run_body;
    return `
          <div class="oi-detail-item oi-detail-full oi-detail-paused">
            <span class="oi-detail-item__label">${escHtml(paused.copy.why_title)}</span>
            <span class="oi-detail-item__value">${escHtml(why)}</span>
          </div>
          <div class="oi-detail-item oi-detail-full oi-detail-paused">
            <span class="oi-detail-item__label">${escHtml(paused.copy.run_title)}</span>
            <span class="oi-detail-item__value">${escHtml(run)}</span>
          </div>`;
  }

  function noticesHtml(resumed) {
    let html = "";
    Object.entries(paused.notices).forEach(([key, text]) => {
      const link =
        key === "slack_connection"
          ? ""
          : `
      <a class="oi-notice__link" href="${escHtml(paused.copy.link_url)}" target="_blank" rel="noopener">${escHtml(paused.copy.link_label)}</a>`;
      html += `<div class="oi-notice oi-notice--paused">
      <p class="oi-notice__text">${escHtml(text)}</p>${link}
    </div>`;
    });
    Object.values(resumed || {}).forEach((text) => {
      html += `<div class="oi-notice oi-notice--resumed">
      <p class="oi-notice__text">${escHtml(text)}</p>
    </div>`;
    });
    return html;
  }

  // Re-apply the server's over-limit set to every row and the page notices.
  function applyPaused(next) {
    if (!next) return;
    paused = {
      ids: (next.ids || []).map(Number),
      types: next.types || {},
      copy: next.copy || {},
      notices: next.notices || {},
      reasons: next.reasons || {},
    };

    tbody?.querySelectorAll("tr.oi-row").forEach((tr) => {
      const id = tr.dataset.id;
      const detail = document.getElementById(`oi-detail-${id}`);
      tr.querySelectorAll(".oi-paused-badge").forEach((el) => el.remove());
      detail
        ?.querySelectorAll(".oi-detail-paused")
        .forEach((el) => el.remove());

      const over = isPaused(id);
      tr.classList.toggle("is-paused", over);
      if (over) {
        tr.querySelector(".oi-col-name")?.insertAdjacentHTML(
          "beforeend",
          pausedBadgeHtml(id),
        );
        detail
          ?.querySelector(".oi-detail-grid")
          ?.insertAdjacentHTML("afterbegin", pausedDetailHtml(id));
      }
    });

    if (noticesEl) noticesEl.innerHTML = noticesHtml(next.resumed);
  }

  /**
   * Insert or update a row in the integration table.
   * record = safeRecord from PHP: { id, name, api_url, api_key_id, trigger, filter_mode, status }
   */
  function upsertRow(record) {
    const existing = tbody?.querySelector(`tr[data-id="${record.id}"]`);
    const existingDetail = document.getElementById(`oi-detail-${record.id}`);
    const keyName = getKeyName(record.api_key_id);
    const keyType = getKeyType(record.api_key_id);
    const isActive = (record.status ?? "active") === "active";
    const isEmail = record.destination_type === "email";
    const isSheets = record.destination_type === "sheets";
    const isSlack = record.destination_type === "slack";
    const filterMode = record.filter_mode || "basic";

    const tr = document.createElement("tr");
    tr.dataset.id = record.id;
    tr.className = `oi-row ${isActive ? "" : "is-inactive"}${isPaused(record.id) ? " is-paused" : ""}`;
    tr.innerHTML = `
      <td class="oi-col-name">
        <strong>${escHtml(record.name || "Integration #" + record.id)}</strong>
        ${record.created_via === "template" ? `<span class="oi-source-badge">🧩 ${cfg.i18n?.badge_template || "Template"}</span>` : ""}
        ${isPaused(record.id) ? pausedBadgeHtml(record.id) : ""}
      </td>
      <td>${escHtml(triggerLabel(record.trigger))}</td>
      <td>${keyName ? `<span class="oi-key-badge">🔑 ${escHtml(keyName)}</span>` : "—"}</td>
      <td class="oi-col-url">${
        isEmail
          ? `✉️ ${escHtml(record.email_to || "")}`
          : isSheets
            ? `📊 ${sheetEndpointHtml()}`
            : isSlack
              ? `💬 ${escHtml(listText("list_slack_channel", "Slack channel"))}`
              : `<code title="${escHtml(record.api_url)}">${escHtml(record.api_url.length > 40 ? record.api_url.slice(0, 40) + "…" : record.api_url)}</code>`
      }</td>
      <td>${isEmail || isSheets || isSlack ? "—" : escHtml(filterMode.charAt(0).toUpperCase() + filterMode.slice(1))}</td>
      <td>
        <label class="oi-toggle" title="${escHtml(cfg.i18n?.toggle_title || "Toggle active")}">
          <input type="checkbox" class="oi-toggle__input js-toggle-integration" data-id="${record.id}" ${isActive ? "checked" : ""}>
          <span class="oi-toggle__track"></span>
        </label>
      </td>
      <td class="oi-col-actions">
        <button type="button" class="oi-btn oi-btn--sm oi-btn--ghost js-edit-integration" data-id="${record.id}">✏️</button>
        <button type="button" class="oi-btn oi-btn--sm oi-btn--danger-ghost js-delete-integration" data-id="${record.id}">🗑</button>
        <button type="button" class="oi-expand-btn js-expand-row" data-id="${record.id}" aria-expanded="false">▶</button>
      </td>`;

    const detailTr = document.createElement("tr");
    detailTr.className = "oi-detail-row";
    detailTr.id = `oi-detail-${record.id}`;
    detailTr.innerHTML = buildDetailRowHtml(record, {
      isEmail,
      isSheets,
      isSlack,
      filterMode,
      keyName,
      keyType,
    });

    if (existing) {
      existing.replaceWith(tr);
      if (existingDetail) existingDetail.replaceWith(detailTr);
      else tr.after(detailTr);
    } else {
      tbody?.appendChild(tr);
      tbody?.appendChild(detailTr);
    }

    // Show table, hide empty state
    listWrap?.classList.remove("is-hidden");
    emptyState?.classList.add("is-hidden");
  }

  function buildDetailRowHtml(
    record,
    { isEmail, isSheets, isSlack, filterMode, keyName, keyType },
  ) {
    const methodAuth = isEmail
      ? "✉️ Email delivery (no HTTP method, no auth)"
      : isSheets
        ? `📊 ${escHtml(listText("list_sheet_method", "Spreadsheet append (no HTTP method, no auth)"))}`
        : isSlack
          ? `💬 ${escHtml(listText("list_slack_method", "Slack webhook (POST, credential in the URL)"))}`
          : `<span class="oi-method-inline">${escHtml(record.http_method || "POST")}</span> ${
              keyName
                ? `${escHtml(keyName)} (${escHtml(keyType)})`
                : "No authentication"
            }`;

    let filterContent = "";
    if (isSheets) {
      filterContent = `<span class="oi-detail-item__value">${escHtml(listText("list_filter_sheets", "Fixed columns — the JSON filter does not apply."))}</span>`;
    } else if (isSlack) {
      filterContent = `<span class="oi-detail-item__value">${escHtml(listText("list_filter_slack", "The JSON filter does not apply to Slack — the message is what gets sent."))}</span>`;
    } else if (isEmail) {
      filterContent = `<span class="oi-detail-item__value">${escHtml(listText("list_filter_email", "The JSON filter does not apply to email — the message body is what gets sent."))}</span>`;
    } else if (filterMode === "basic") {
      filterContent = record.payload
        ? `<pre>${escHtml(record.payload)}</pre>`
        : `<span class="oi-detail-item__value">No custom payload — the full WooCommerce order data is sent.</span>`;
    } else if (filterMode === "advanced") {
      filterContent = `<div class="oi-field-list">${(
        record.selected_fields || []
      )
        .map((f) => `<span class="oi-field-chip">${escHtml(f)}</span>`)
        .join("")}</div>`;
    } else if (filterMode === "expert") {
      filterContent = `<pre>${escHtml(record.raw_json_override || "")}</pre>`;
    }

    const destinationDetail = isEmail
      ? `
        <div class="oi-detail-item">
          <span class="oi-detail-item__label">Subject</span>
          <span class="oi-detail-item__value">${escHtml(record.email_subject || "")}</span>
        </div>
        <div class="oi-detail-item">
          <span class="oi-detail-item__label">Intro</span>
          <span class="oi-detail-item__value">${escHtml(record.email_preamble || "")}</span>
        </div>`
      : isSheets
        ? sheetDetailHtml()
        : isSlack
          ? slackDetailHtml(record)
          : `
        <div class="oi-detail-item oi-detail-full">
          <span class="oi-detail-item__label">Full endpoint</span>
          <span class="oi-detail-item__value">${escHtml(record.api_url || "")}</span>
        </div>`;

    return `
      <td class="oi-detail-cell" colspan="7">
        <div class="oi-detail-grid">
          ${isPaused(record.id) ? pausedDetailHtml(record.id) : ""}
          <div class="oi-detail-item">
            <span class="oi-detail-item__label">Trigger</span>
            <span class="oi-detail-item__value">${escHtml(triggerDetail(record.trigger))}</span>
          </div>
          <div class="oi-detail-item">
            <span class="oi-detail-item__label">Method / Authentication</span>
            <span class="oi-detail-item__value">${methodAuth}</span>
          </div>
          <div class="oi-detail-item">
            <span class="oi-detail-item__label">Created</span>
            <span class="oi-detail-item__value">${escHtml(formatCreatedAt(record.created_at))}</span>
          </div>
          ${destinationDetail}
          <div class="oi-detail-item oi-detail-full">
            <span class="oi-detail-item__label">Filter content</span>
            ${filterContent}
          </div>
        </div>
      </td>`;
  }

  function removeRow(id) {
    tbody?.querySelector(`tr[data-id="${id}"]`)?.remove();
    document.getElementById(`oi-detail-${id}`)?.remove();
    if (tbody && tbody.rows.length === 0) {
      listWrap?.classList.add("is-hidden");
      emptyState?.classList.remove("is-hidden");
    }
  }

  function escHtml(str) {
    return String(str ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  // Formats a MySQL "Y-m-d H:i:s" timestamp (site local time) into a readable string.
  function formatCreatedAt(mysqlDate) {
    if (!mysqlDate) return "—";
    const d = new Date(mysqlDate.replace(" ", "T"));
    if (isNaN(d.getTime())) return "—";
    return d.toLocaleString(undefined, {
      dateStyle: "medium",
      timeStyle: "short",
    });
  }

  // ===========================================================================
  // Upgrade Modal
  // ===========================================================================

  const upgradeModal = document.getElementById("anyapi-upgrade-modal");
  const modalBody = document.getElementById("modal-body");
  const modalCloseBtn = upgradeModal?.querySelector(".upgrade-modal__close");
  const modalBackdrop = upgradeModal?.querySelector(".upgrade-modal__backdrop");

  const upgradeCases = window.anyapiUpgrade?.cases || {};

  function fillPlanColumn(selector, column) {
    const col = upgradeModal.querySelector(selector);
    if (!col) return;
    const keys = col.querySelector(".modal-plan__keys");
    const rest = col.querySelector(".modal-plan__rest");
    if (keys) {
      keys.replaceChildren();
      (Array.isArray(column?.headline) ? column.headline : []).forEach(
        (item) => {
          const li = document.createElement("li");
          li.className = "modal-plan__key";
          li.textContent = item;
          keys.appendChild(li);
        },
      );
    }
    if (rest) rest.textContent = column?.rest || "";
  }

  function openUpgradeModal(caseKey, overrideMessage, primary) {
    if (!upgradeModal) return;

    const upgradeCase = Object.prototype.hasOwnProperty.call(
      upgradeCases,
      caseKey,
    )
      ? upgradeCases[caseKey]
      : null;

    if (modalBody)
      modalBody.textContent = overrideMessage || upgradeCase?.lede || "";

    const titleEl = document.getElementById("modal-title");
    const primaryWrap = document.getElementById("modal-primary-action");
    const primaryLink = document.getElementById("modal-primary-link");

    if (titleEl) {
      titleEl.textContent =
        upgradeCase?.title ||
        titleEl.dataset.defaultTitle ||
        titleEl.textContent;
    }

    // Unknown case leaves both columns empty rather than showing another case's numbers.
    fillPlanColumn(".modal-plan--current", upgradeCase?.current);
    fillPlanColumn(".modal-plan--highlight", upgradeCase?.lite);

    if (primaryWrap && primaryLink) {
      if (primary?.url) {
        primaryLink.href = primary.url;
        primaryLink.textContent = primary.label || "Continue";
        primaryWrap.hidden = false;
      } else {
        primaryWrap.hidden = true;
      }
    }

    upgradeModal.style.display = "flex";
    document.body.style.overflow = "hidden";
    setTimeout(() => modalCloseBtn?.focus(), 50);
  }

  function closeUpgradeModal() {
    if (!upgradeModal) return;
    upgradeModal.style.display = "none";
    document.body.style.overflow = "";
  }

  modalCloseBtn?.addEventListener("click", closeUpgradeModal);
  modalBackdrop?.addEventListener("click", closeUpgradeModal);
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && upgradeModal?.style.display === "flex")
      closeUpgradeModal();
  });

  // ===========================================================================
  // Init
  // ===========================================================================

  updateFilterModeUI();
  renderSelectedFields();
  updateJsonPreview();
  switchStep(1);

  // F-11: template prefill handoff from the Templates page (same-page wizard).
  document.addEventListener("anyapi:open-template", function (e) {
    if (!e.detail) return;
    applyTemplatePreset(e.detail.tplId, e.detail.variant || "default");
    syncEmailMode();
  });

  // Upgrade modal requests from other bundles (templates, API keys).
  document.addEventListener("anyapi:upgrade", function (e) {
    if (!e.detail) return;
    openUpgradeModal(e.detail.case, e.detail.message);
  });
});
