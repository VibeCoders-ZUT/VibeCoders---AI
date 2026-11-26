import js from "@eslint/js";
import globals from "globals";

export default [
    {
        ignores: ["assets/vendor/**", "node_modules/**"]
    },
    {
        ...js.configs.recommended,
        files: ["assets/**/*.js"],
        languageOptions: {
            ecmaVersion: "latest",
            sourceType: "module",
            globals: globals.browser
        }
    }
];
