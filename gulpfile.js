import gulp from 'gulp'
import yargs from 'yargs'
import { directoryExists, buildJs, buildCss, copyImages, copyFonts, buildIcons, combineCss, cleanTmp, cleanDist, getAssets } from './.build/gulp.js'
import path from 'path'

// Parse CLI arguments
const { argv } = yargs(process.argv)

// Build an individual asset
const buildAsset = (assetName, mode) => gulp.series(
	gulp.parallel(
		buildJs.bind(null, assetName, mode),
		buildCss.bind(null, assetName, mode),
		copyImages.bind(null, assetName),
		copyFonts.bind(null, assetName),
		buildIcons.bind(null, assetName)
	),
	combineCss.bind(null, assetName, mode),
	cleanTmp.bind(null, assetName),
)

// Run a composed gulp task and wait until it's done
const runTask = (task) => new Promise((resolve, reject) => {
	task((error) => error ? reject(error) : resolve())
})

// Rebuild only the changed asset, without cleaning or re-registering watchers
const watchAsset = (assetName, mode) => {
	const watchPath = path.resolve(`assets/${assetName}/src/**/*`)

	gulp.watch(watchPath, buildAsset(assetName, mode))
}

const createTask = (mode, watch = false) => gulp.series(
	() => cleanDist(argv.assetName),
	async () => {
		const assets = argv.assetName ? [argv.assetName] : getAssets()
		if (!assets.length) throw new Error('No assets found')

		for (const asset of assets) {
			if (!directoryExists(`assets/${asset}`)) {
				throw new Error(`Asset "${asset}" does not exist`)
			}
		}

		await Promise.all(assets.map((asset) => runTask(buildAsset(asset, mode))))

		if (watch) {
			assets.forEach((asset) => watchAsset(asset, mode))
		}
	}
)

gulp.task('dev', createTask('dev'))
gulp.task('prod', createTask('prod'))
gulp.task('watch', createTask('dev', true))
gulp.task('watch-prod', createTask('prod', true))