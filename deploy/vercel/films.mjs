// Vercel preview, after the web build (vercel.json → buildCommand): the lesson films of the
// course package (curso/4_videos, as its index videos.json lists them) copied into the site
// under a name drawn for this deploy, each with its cover (.jpg) and subtitles (.vtt), and the
// list of those names (the film's name in the package → its name in the site) for the API
// function. Only PlaybackController hands a name out, behind the lesson's gate: no film is
// at an address anyone can guess from the lesson, and a name handed out stops working at
// the next deploy. The real server has no copy: its videos are on Bunny Stream.
//
//   node deploy/vercel/films.mjs [site folder] [list]
//   (by default web/dist/video and api/storage/app/vercel-films.json)
import { randomBytes } from 'node:crypto';
import { copyFileSync, existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { basename, dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const [site = join(root, 'web/dist/video'), list = join(root, 'api/storage/app/vercel-films.json')] = process.argv.slice(2);
const films = join(root, 'curso/4_videos');
const { videos } = JSON.parse(readFileSync(join(films, 'videos.json'), 'utf8'));

mkdirSync(site, { recursive: true });
const names = {};
for (const video of videos) {
  const name = randomBytes(16).toString('hex');
  for (const [file, extension] of [[video.video, 'mp4'], [video.portada, 'jpg'], [video.subtitulos_vtt, 'vtt']]) {
    const source = join(films, file);
    if (!existsSync(source)) throw new Error(`videos.json names ${file}, which is not in curso/4_videos`);
    copyFileSync(source, join(site, `${name}.${extension}`));
  }
  names[basename(video.video, '.mp4')] = name;
}

mkdirSync(dirname(list), { recursive: true });
writeFileSync(list, `${JSON.stringify(names, null, 2)}\n`);
console.log(`▸ ${videos.length} lesson films copied into the site under this deploy's names`);
