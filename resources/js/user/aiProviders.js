/**
 * Helpers shared by the AI provider list, its form and the task card. `catalogue` is
 * config/ai-documents.php `providers`, as put on the page by UserController::aiSettings().
 */
const pageCatalogue = () => globalThis.window?.aiProviders || {};

/** What the provider is, e.g. "OpenAI, gpt-5.6-luna". */
export function providerDescription(config, catalogue = pageCatalogue()) {
  return `${catalogue[config.provider]?.name || config.provider}, ${config.model}`;
}

/** The name given by the user, or what the provider is. */
export function providerLabel(config, catalogue = pageCatalogue()) {
  return config.name || providerDescription(config, catalogue);
}

/** Whether the model is still offered. Deprecated models are, until they are removed. */
export function isModelAvailable(config, catalogue = pageCatalogue()) {
  const provider = catalogue[config.provider];

  if (provider?.custom_models) {
    return true;
  }

  const models = provider?.models || {};

  return Array.isArray(models)
    ? models.includes(config.model)
    : Object.hasOwn(models, config.model);
}

/** The entries of `selected` that differ from `saved`. */
export function changedAssignments(selected, saved) {
  return Object.fromEntries(
    Object.entries(selected).filter(([task, value]) => value !== saved[task]),
  );
}

/**
 * The selection after the server state was reloaded: unsaved choices stay, except those of
 * providers that no longer exist.
 */
export function mergeAssignments(selected, saved, reloaded, providers) {
  const unsaved = Object.entries(changedAssignments(selected, saved)).filter(
    ([, value]) =>
      typeof value !== 'number' || providers.some(({ id }) => id === value),
  );

  return { ...reloaded, ...Object.fromEntries(unsaved) };
}

/**
 * Tests a connection without saving anything. Never rejects.
 *
 * @returns {Promise<{success: boolean, message: string, errors?: Object}>} `errors` are the
 *          validation errors by field.
 */
export async function testProvider(data) {
  try {
    const response = await window.axios.post(
      window.route('api.v1.ai.providers.test'),
      data,
    );

    return { success: true, message: response.data.message };
  } catch (error) {
    const body = error.response?.data;

    return {
      success: false,
      message:
        body?.error?.message ||
        body?.message ||
        window.__('Connection test failed'),
      errors: error.response?.status === 422 ? body?.errors : undefined,
    };
  }
}
