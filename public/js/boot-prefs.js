// Script classique synchrone (dans <head>, avant les feuilles de style) : applique thème et langue sans flash.
(function () {
  var THEMES = ['meadow', 'night', 'autumn', 'ocean'];
  var LANGS = ['en', 'fr'];
  try {
    var data = JSON.parse(window.localStorage.getItem('jdm.prefs.v1'));
    if (data && typeof data === 'object') {
      var root = document.documentElement;
      if (THEMES.indexOf(data.theme) !== -1) root.setAttribute('data-theme', data.theme);
      if (LANGS.indexOf(data.lang) !== -1) root.setAttribute('lang', data.lang);
    }
  } catch (e) {
    // défauts du HTML
  }
})();
