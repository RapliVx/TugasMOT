import '../css/app.css';
import { initMaterialComponents } from './core/material.js';
import { initThemeToggle } from './modules/theme.js';
import { initFilterChips } from './modules/filter-navigation.js';
import { initDeleteDialog, initFilterDialog, initVerifyDialog } from './modules/dialogs.js';
import {
  initFabNavigation,
  initTaskForm,
  initFormLoadingAndExternalSubmit,
  initSnackbar,
} from './modules/forms.js';

initMaterialComponents();
initThemeToggle();
initFilterChips();
initFabNavigation();
initDeleteDialog();
initFilterDialog();
initVerifyDialog();
initTaskForm();
initFormLoadingAndExternalSubmit();
initSnackbar();
