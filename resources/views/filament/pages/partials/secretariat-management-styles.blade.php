<style>
/* Scoped to management secretariat pages; no application-wide overrides. */
.secretariat-management-ui{--sm-bg:#fff;--sm-soft:#f8fafc;--sm-text:#172033;--sm-muted:#475569;--sm-border:#998ba4;--sm-line:#e4dae9;--sm-field-bg:#fcfaff;--sm-focus:#714395;--sm-selected:#f4ecfa;--sm-accent:#a16207;--sm-danger:#b91c1c;--sm-error:#fef2f2;display:grid;gap:1rem;color:var(--sm-text);min-width:0}
.dark .secretariat-management-ui{--sm-bg:#182235;--sm-soft:#101827;--sm-text:#f8fafc;--sm-muted:#cbd5e1;--sm-border:#8b789d;--sm-line:#51435e;--sm-field-bg:#282132;--sm-focus:#d9b8ff;--sm-selected:#3c294e;--sm-accent:#fbbf24;--sm-danger:#fca5a5;--sm-error:#451a1a}
.secretariat-management-ui *{box-sizing:border-box}
.secretariat-management-ui label:has(> :is(input:not([type=checkbox],[type=radio]),select,textarea)){display:grid;gap:.45rem;min-width:0;font-size:.95rem;font-weight:700;line-height:1.75;color:var(--sm-text)}
.secretariat-management-ui label:has(> input[type=checkbox]),.secretariat-management-ui label:has(> input[type=radio]){display:flex;align-items:center;gap:.5rem;min-height:44px;font-weight:550;line-height:1.65}
.secretariat-management-ui input[type=checkbox],.secretariat-management-ui input[type=radio]{appearance:auto;accent-color:var(--sm-accent);width:1.15rem;height:1.15rem;flex:none}
.secretariat-management-ui :is(input:not([type=checkbox],[type=radio],[type=hidden],[type=button],[type=submit]),select,textarea){width:100%;min-width:0;min-height:46px;padding:.65rem .75rem;line-height:1.65;border:1px solid var(--sm-border);border-radius:.8rem;background:var(--sm-field-bg);color:var(--sm-text);font:inherit;outline:none}
.secretariat-management-ui textarea{min-height:115px;resize:vertical}
.secretariat-management-ui :is(input,textarea)::placeholder{color:var(--sm-muted);opacity:.85}
.secretariat-management-ui :is(input,select,textarea):focus{border-color:var(--sm-focus);outline:2px solid var(--sm-focus);outline-offset:2px}
.secretariat-management-ui :is(input,select,textarea)[aria-invalid=true]{border-color:var(--sm-danger)}
.secretariat-management-ui .fi-input-wrp{border:1px solid var(--sm-border);border-radius:.8rem;background:var(--sm-field-bg);min-height:46px;box-shadow:none}
.secretariat-management-ui .fi-input-wrp:focus-within{border-color:var(--sm-focus);outline:2px solid var(--sm-focus);outline-offset:2px}
.secretariat-management-ui .fi-input-wrp :is(input:not([type=checkbox],[type=radio]),select,textarea){border:0;outline:none;min-height:42px;border-radius:.45rem;box-shadow:none}
.secretariat-management-ui :is(.fi-fo-field-wrp-label,.fi-fo-field-wrp-label-text){font-weight:750;color:var(--sm-text)}
.secretariat-management-ui .fi-fo-field-wrp-error-message,.secretariat-management-ui .text-danger-600{color:var(--sm-danger);font-weight:650}
.secretariat-management-ui .sm-required{font-size:.72rem;font-weight:800;color:var(--sm-danger);margin-inline-start:.35rem;border:1px solid transparent;background:var(--sm-error);border-radius:.45rem;padding:.1rem .35rem;display:inline-block;width:max-content}
.secretariat-management-ui .sm-optional,.secretariat-management-ui .sm-help{font-size:.82rem;color:var(--sm-muted);line-height:1.8}
.secretariat-management-ui :is(.fi-btn,button[wire\:click],button[type=submit]){min-height:44px}
.secretariat-management-ui .sm-card{border:1px solid var(--sm-line);border-radius:1rem;background:var(--sm-bg);padding:clamp(.85rem,2vw,1.3rem);display:grid;gap:.8rem;min-width:0}
.secretariat-management-ui .sm-action-card{border:1px solid var(--sm-border);box-shadow:0 2px 10px #5930800b}
.secretariat-management-ui .sm-section-title{font-size:1.08rem;font-weight:800;line-height:1.7;color:var(--sm-text)}
.secretariat-management-ui .sm-intro{font-size:1.25rem;font-weight:800;line-height:1.65}
.secretariat-management-ui .sm-meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,150px),1fr));gap:.6rem}
.secretariat-management-ui .sm-meta>div,.secretariat-management-ui .sm-result{padding:.75rem;border-radius:.7rem;background:var(--sm-soft);border:1px solid var(--sm-line);min-width:0;overflow-wrap:anywhere}
.secretariat-management-ui .sm-meta strong{display:block;font-weight:750;line-height:1.7}
.secretariat-management-ui .sm-actions{display:flex;flex-wrap:wrap;align-items:center;gap:.65rem}
.secretariat-management-ui .sm-summary{border:1px solid var(--sm-line);background:var(--sm-error);color:var(--sm-danger);padding:.8rem;border-radius:.65rem;font-weight:650;line-height:1.8}
.secretariat-management-ui .sm-copy{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.95}
.secretariat-management-ui .sm-field{display:grid;gap:.45rem;min-width:0}
.secretariat-management-ui .sm-field>label{font-weight:750}
.secretariat-management-ui table{border-collapse:separate;border-spacing:0;border:1px solid var(--sm-line);border-radius:.65rem;overflow:hidden}
.secretariat-management-ui table th{background:var(--sm-soft);color:var(--sm-text);font-weight:800;padding:.6rem .65rem;text-align:right}
.secretariat-management-ui table td{border-block-end:1px solid var(--sm-line);padding:.6rem .65rem;line-height:1.8}
.secretariat-management-ui table tr:last-child td{border-block-end:0}
.secretariat-management-ui details.sm-card>summary{cursor:pointer;font-size:1rem;font-weight:800;line-height:1.8}
.secretariat-management-ui .sm-kpi{display:grid;gap:.4rem;border:1px solid var(--sm-line);border-radius:.75rem;background:var(--sm-soft);padding:.85rem;min-width:0}
.secretariat-management-ui .sm-kpi[aria-pressed=true]{border:1px solid var(--sm-focus);background:var(--sm-selected)}
.secretariat-management-ui .sm-kpi strong{font-size:1.65rem;line-height:1.3}
.secretariat-management-ui .sm-kpi:focus-visible{outline:2px solid var(--sm-focus);outline-offset:2px}
.secretariat-management-ui .sm-form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:1rem}
.secretariat-management-ui .sm-full{grid-column:1/-1}
@media(max-width:640px){.secretariat-management-ui{gap:.75rem}.secretariat-management-ui .sm-actions>*{width:100%;justify-content:center}.secretariat-management-ui .sm-form-grid{grid-template-columns:1fr!important}.secretariat-management-ui :is(input,select,textarea){font-size:16px}.secretariat-management-ui .sm-meta{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
