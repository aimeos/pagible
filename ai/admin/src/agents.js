/** @license MIT, https://opensource.org/license/mit */

// maximum number of agents the server deletes at once, see dropAgent in the GraphQL schema
export const DROP_BATCH = 500;

// milliseconds between the list updates while agents are running
export const POLL_INTERVAL = 15000;

// runs loaded at once, the server returns at most 100
export const RUNS_PAGE = 20;
export const RUNS_MAX = 100;

// agent settings until the server returned them
export const serverDefaults = () => ({ enabled: true, actions: [], events: [], editor: "" });

// default values of the agent form
export const blank = () => ({
  name: "",
  prompt: "",
  status: false,
  schedule: "",
  events: [],
});

// form values of an agent returned by the server
export function toForm(item) {
  return {
    name: item.name,
    prompt: item.prompt,
    status: item.status,
    schedule: item.schedule ?? "",
    events: [...item.events],
  };
}

// GraphQL input of the form values, empty optional values are removed on the server
export function toInput(form) {
  return {
    name: form.name.trim(),
    prompt: form.prompt.trim(),
    status: form.status,
    schedule: (form.schedule ?? "").trim() || null,
    events: form.events,
  };
}

// JSON scalars are returned as strings by the server
function json(value) {
  if (typeof value !== "string") return value ?? null;

  try {
    return JSON.parse(value);
  } catch {
    return null;
  }
}

// run returned by the server with parsed JSON fields
export function toRun(run) {
  return {
    ...run,
    items: json(run.items),
    changes: json(run.changes),
    steps: json(run.steps),
    usage: json(run.usage),
  };
}

/**
 * Lists with the drafts of agents, filtered by the editor name returned by the server
 *
 * @param {Function} $pgettext Translation function of the component
 * @returns {Array} Lists with type, path and translated name
 */
export function draftLists($pgettext) {
  return [
    { type: "page", path: "/pages", text: $pgettext("agents", "Pages") },
    { type: "element", path: "/elements", text: $pgettext("agents", "Elements") },
    { type: "file", path: "/files", text: $pgettext("agents", "Files") },
  ];
}

/**
 * Cron shortcuts offered for the schedule
 *
 * @param {Function} $pgettext Translation function of the component
 * @returns {Array} List of objects with "title" and "value" properties
 */
export function scheduleShortcuts($pgettext) {
  return [
    { value: "@hourly", title: $pgettext("agents", "Hourly") },
    { value: "@daily", title: $pgettext("agents", "Daily at midnight") },
    { value: "@weekly", title: $pgettext("agents", "Weekly on Sundays") },
    { value: "@monthly", title: $pgettext("agents", "Monthly on the 1st") },
    { value: "@yearly", title: $pgettext("agents", "Yearly on January 1st") },
  ];
}

// cron expressions with five fields like "0 6 * * 1", checked by the server in detail
export function validSchedule(value) {
  const schedule = (value ?? "").trim();
  return !schedule || /^(@(yearly|annually|monthly|weekly|daily|midnight|hourly)|(\S+\s+){4}\S+)$/i.test(schedule);
}

/**
 * Translated name of a run status
 *
 * @param {Function} $pgettext Translation function of the component
 * @param {String} status Status reported by the server
 * @returns {String} Translated text
 */
export function statusText($pgettext, status) {
  return {
    running: $pgettext("agents", "Running"),
    done: $pgettext("agents", "Done"),
    failed: $pgettext("agents", "Failed"),
  }[status] || status || "";
}

/**
 * Translated name of a run trigger
 *
 * @param {Function} $pgettext Translation function of the component
 * @param {String} trigger Trigger reported by the server
 * @returns {String} Translated text
 */
export function triggerText($pgettext, trigger) {
  return {
    schedule: $pgettext("agents", "Scheduled"),
    event: $pgettext("agents", "Content changes"),
    manual: $pgettext("agents", "Started manually"),
  }[trigger] || trigger || "";
}

/**
 * Translated name of the content type of a changed item
 *
 * @param {Function} $pgettext Translation function of the component
 * @param {String} type Content type reported by the server
 * @returns {String} Translated type
 */
export function itemTypeText($pgettext, type) {
  return {
    page: $pgettext("agents", "Page"),
    element: $pgettext("agents", "Element"),
    file: $pgettext("agents", "File"),
  }[type] || type || "";
}

/**
 * Translated change of a changed item
 *
 * @param {Function} $pgettext Translation function of the component
 * @param {String} action Change reported by the server
 * @returns {String} Translated change
 */
export function actionText($pgettext, action) {
  return {
    added: $pgettext("agents", "added"),
    saved: $pgettext("agents", "saved"),
    published: $pgettext("agents", "published"),
    moved: $pgettext("agents", "moved"),
    dropped: $pgettext("agents", "deleted"),
    purged: $pgettext("agents", "deleted permanently"),
    restored: $pgettext("agents", "restored"),
    translated: $pgettext("agents", "translated"),
  }[action] || action || "";
}

// admin route of a changed item, NULL for unknown types
export function itemRoute(item) {
  const path = { page: "/pages/", element: "/elements/", file: "/files/" }[item.type];
  return path && item.id ? path + item.id : null;
}

// theme color of a run status
export function statusColor(status) {
  return { done: "success", failed: "error", running: "info" }[status];
}
