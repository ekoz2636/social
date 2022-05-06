const mix = require('laravel-mix');

/*
 |--------------------------------------------------------------------------
 | Mix Asset Management
 |--------------------------------------------------------------------------
 |
 | Mix provides a clean, fluent API for defining some Webpack build steps
 | for your Laravel application. By default, we are compiling the Sass
 | file for the application as well as bundling up all the JS files.
 |
 */

// merge
mix.js('resources/src/app.js', 'public/js')
    .js('resources/src/auth/entries/index.js', 'public/js/auth')
    .js('resources/src/profile/entries/view.js', 'public/js/profile')
    .js('resources/src/profile/entries/edit.js', 'public/js/profile')
    .js('resources/src/profile/entries/settings.js', 'public/js/profile')
    .js('resources/src/dialog/entries/list.js', 'public/js/dialog')
    .js('resources/src/dialog/entries/index.js', 'public/js/dialog')
    .sass('resources/scss/main.scss', 'public/css')
    .sass('resources/scss/auth.scss', 'public/css')
    .sass('resources/scss/profile.scss', 'public/css')
    .sass('resources/scss/dialogs.scss', 'public/css')
    .copyDirectory('resources/images', 'public/images')
    .copyDirectory('resources/fonts', 'public/fonts')
;

// browserSync
mix.browserSync('lara.local');

// webpack config
mix.webpackConfig({
    resolve: {
        extensions: ['.ts', '.js', '.json'],
    },
    module: {
        loaders: [{
          test: /\.vue$/,
          loader: 'vue'
        }, {
          test: /\.vuex$/,
          loader: 'vuex'
        }, {
          test: /\.s[a|c]ss$/,
          loader: 'style!css!sass'
        }]
    },
});
