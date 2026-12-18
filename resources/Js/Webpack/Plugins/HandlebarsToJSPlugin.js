/**
 * Handlebars Webpack Plugin
 *
 * Precompile Handlebars partials into CommonJS modules after Webpack emits its assets.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2024-2026 Kévin Zarshenas
 */

/**
 * Dependances
 */

// Load the Handlebars compiler
const Handlebars = require("handlebars");

// Resolve partial and output paths
const path = require("path");

// Access the filesystem
const fs = require("fs");

/**
 * Handlebars To JS Plugin
 *
 * Name each compiled partial with the content hash of the Webpack index bundle.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2024-2026 Kévin Zarshenas
 */
class HandlebarsToJSPlugin {

    /** Public Methods
     ******************************************************
     */

    /**
     * Configure Partial Compilation
     *
     * @param {Object} options Plugin configuration
     * @param {string[]} options.partialDirs Source directories, with the first used for compilation
     */
    constructor(options){

        // Store the plugin options
        this.options = options;

        // Bind the cleanup method to this instance
        this.cleanDirectory = this.cleanDirectory.bind(this);

    }

    /**
     * Register the Webpack Hook
     *
     * Rebuild the partial modules after Webpack writes the index bundle.
     *
     * @param {import("webpack").Compiler} compiler Webpack compiler
     * @returns {void}
     */
    apply(compiler){

        // Register the asynchronous post-emission hook
        compiler.hooks.afterEmit.tapAsync("HandlebarsToJSPlugin", (compilation, callback) => {

            // Select the first partials directory
            const partialsDir = this.options.partialDirs[0];

            // Resolve the compiled partials directory
            const outputDir = path.resolve(__dirname, "public/dist/partials");

            // Clear previous output before reading the partials
            this.cleanDirectory(outputDir);

            // List the source files
            fs.readdir(partialsDir, (err, files) => {

                // Check for a directory read error
                if(err)

                    // Propagate the filesystem error
                    throw err;

                // Compile each source file
                files.forEach(file => {

                    // Resolve the source path
                    const filePath = path.join(partialsDir, file);

                    // Read the template as UTF-8
                    const fileContent = fs.readFileSync(filePath, "utf-8");

                    // Precompile the Handlebars template
                    const compiledTemplate = Handlebars.precompile(fileContent);

                    // List the emitted Webpack assets
                    const outputFiles = fs.readdirSync(outputDir + "/..");

                    // Capture the hexadecimal hash in the index filename
                    const hashRegex = /index\.([a-f0-9]+)\.js/;

                    // Leave the hash empty when no filename matches
                    let contentHash = "";

                    // Inspect each emitted filename
                    outputFiles.forEach(outputFile => {

                        // Match the index bundle pattern
                        const match = outputFile.match(hashRegex);

                        // Check for a matching bundle
                        if(match)

                            // Keep the last matching hash
                            contentHash = match[1];

                    });

                    // Build the output path from the partial name and bundle hash
                    const jsFilePath = path.join(
                        outputDir,
                        `${file.replace(/\.hbs$/, "")}.${contentHash}.js`
                    );

                    // Export the compiled template as a CommonJS module
                    fs.writeFileSync(jsFilePath, `module.exports = ${compiledTemplate};`);

                });

                // Signal completion to Webpack
                callback();

            });

        });

    }

    /**
     * Clean the Output Directory
     *
     * Remove existing files or create the directory and its parents.
     *
     * @param {string} directory Directory for compiled partials
     * @returns {void}
     */
    cleanDirectory(directory){

        // Check whether the output directory exists
        if(fs.existsSync(directory)){

            // Visit each directory entry
            fs.readdirSync(directory).forEach(file => {

                // Resolve the entry path
                const filePath = path.join(directory, file);

                // Remove the previous output file
                fs.unlinkSync(filePath);

            });

        }else{

            // Create the missing directory hierarchy
            fs.mkdirSync(directory, {recursive: true});

        }

    }

}

// Export the Webpack plugin
module.exports = HandlebarsToJSPlugin;
