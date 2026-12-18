/**
 * templates.js
 *
 * Integration Templates page: card interactions, variant toggle.
 */

document.addEventListener("DOMContentLoaded", function () {
  const page = document.getElementById("anyapi-templates-page");
  if (!page) return;

  // ===========================================================================
  // Card interactions
  // ===========================================================================

  document.querySelectorAll(".tpl-card").forEach((card) => {
    card.addEventListener("click", () => {
      if (card.classList.contains("is-locked")) {
        document.dispatchEvent(
          new CustomEvent("anyapi:upgrade", {
            detail: { case: "templates", message: card.dataset.lockMessage },
          }),
        );
        return;
      }
      document.dispatchEvent(
        new CustomEvent("anyapi:open-template", {
          detail: { tplId: card.dataset.tpl, variant: "default" },
        }),
      );
    });
  });
});
