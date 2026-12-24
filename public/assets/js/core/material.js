import '../../vendor/material/elements/css/top-app-bar.js';
import '../../vendor/material/elements/css/navigation-bar.js';
import '../../vendor/material/elements/css/button.js';
import '../../vendor/material/elements/css/icon-button.js';
import '../../vendor/material/elements/css/extended-fab.js';
import '../../vendor/material/elements/css/card.js';
import '../../vendor/material/elements/css/checkbox.js';
import '../../vendor/material/elements/css/chips.js';
import '../../vendor/material/elements/css/dialog.js';
import '../../vendor/material/elements/css/progress.js';
import '../../vendor/material/elements/css/radios.js';
import '../../vendor/material/elements/css/select.js';
import '../../vendor/material/elements/css/snackbar.js';
import '../../vendor/material/elements/css/text-field.js';

import { registerStyles, s_ripple, s_card } from '../../vendor/material/elements/styles.js';
import { defineTopAppBar } from '../../vendor/material/elements/top-app-bar.js';
import { defineNavigationBar } from '../../vendor/material/elements/navigation-bar.js';
import { defineButton } from '../../vendor/material/elements/button.js';
import { defineIconButton } from '../../vendor/material/elements/icon-button.js';
import { defineExtendedFab } from '../../vendor/material/elements/extended-fab.js';
import { defineCard } from '../../vendor/material/elements/card.js';
import { defineCheckbox } from '../../vendor/material/elements/checkbox.js';
import { defineChips } from '../../vendor/material/elements/chips.js';
import { defineDialog } from '../../vendor/material/elements/dialog.js';
import { defineProgress } from '../../vendor/material/elements/progress.js';
import { defineRadios } from '../../vendor/material/elements/radios.js';
import { defineSelect } from '../../vendor/material/elements/select.js';
import { defineSnackbar } from '../../vendor/material/elements/snackbar.js';
import { defineTextField } from '../../vendor/material/elements/text-field.js';

const shadowIconCss = `
.material-symbols-outlined {
  font-family: 'Material Symbols Outlined';
  font-weight: normal;
  font-style: normal;
  font-size: 20px;
  line-height: 1;
  letter-spacing: normal;
  text-transform: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  white-space: nowrap;
  word-wrap: normal;
  direction: ltr;
  -webkit-font-smoothing: antialiased;
  text-rendering: optimizeLegibility;
  font-feature-settings: 'liga';
}
.mtrl-icon-button .material-symbols-outlined,
.mtrl-navigation-bar__icon .material-symbols-outlined,
.mtrl-extended-fab .material-symbols-outlined {
  font-size: 24px;
}
.mtrl-chip .material-symbols-outlined {
  font-size: 18px;
}
`;

const customCardCss = `
.mtrl-card {
  height: 100%;
  border-radius: var(--task-card-radius, var(--mtrl-sys-shape-corner-medium, 12px)) !important;
}
.mtrl-card__header {
  padding: 14px 16px 8px;
  gap: 12px;
}
.mtrl-card__header-text {
  min-width: 0;
  flex: 1 1 auto;
}
.mtrl-card__header-title {
  font-size: 15px !important;
  line-height: 20px !important;
  font-weight: 700 !important;
  white-space: normal !important;
  overflow: visible !important;
  text-overflow: clip !important;
  word-break: break-word;
}
.mtrl-card__header-subtitle {
  font-size: 12px !important;
  line-height: 16px !important;
  white-space: normal !important;
  word-break: break-word;
}
`;

export function initMaterialComponents() {
  registerStyles({
    ripple: `${s_ripple}\n${shadowIconCss}`,
    card: `${s_card}\n${customCardCss}`,
  });

  defineTopAppBar();
  defineNavigationBar();
  defineButton();
  defineIconButton();
  defineExtendedFab();
  defineCard();
  defineCheckbox();
  defineChips();
  defineDialog();
  defineProgress();
  defineRadios();
  defineSelect();
  defineSnackbar();
  defineTextField();
}
