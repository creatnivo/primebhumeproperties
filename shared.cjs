require('node:fs').mkdirSync('.shared',{recursive:true})
const fs = require('node:fs')
const {execFileSync} = require('node:child_process')
const dir = fs.mkdtempSync('.shared/build-')
for (const file of ['app','public','package.json','next.config.js']) {
  fs.cpSync(file, dir+'/'+file, {recursive:true, filter: p=>!/^app[\\/]api$/.test(p)})
}
execFileSync(process.execPath,[require.resolve('next/dist/bin/next'),'build','--webpack'],{
  cwd:dir, stdio:'inherit', env:{...process.env,SHARED_HOST:'1'}
})
const html = fs.readFileSync(dir+'/out/index.html','utf8')
if (html.includes('/primebhumeproperties.com/')) throw Error('Unexpected subdirectory')
for (const path of ['_next/', '0.jpg', '6.jpg']) {
  if (!html.includes('/'+path)) throw Error('Missing asset '+path)
}
// Only listed property names (plus "General enquiry") are accepted by the PHP endpoint.
const projects = [...fs.readFileSync('app/listings.js','utf8').matchAll(/^\s*\['([^']+)'/gm)].map(m=>m[1])
if (!projects.length) throw Error('No listings found for enquiry.php')
const php = fs.readFileSync('hosting/enquiry.php','utf8')
if (!php.includes("'__PROJECTS__'")) throw Error('enquiry.php project placeholder missing')
fs.writeFileSync(dir+'/out/enquiry.php', php.replace("'__PROJECTS__'", ()=>"'"+JSON.stringify(projects).replace(/\\/g,'\\\\').replace(/'/g,"\\'")+"'"))
// Allow only the generated inline Next.js scripts under the portfolio's Apache CSP.
const crypto = require('node:crypto')
const hashes = new Set()
for (const file of fs.readdirSync(dir+'/out',{recursive:true}).filter(f=>f.endsWith('.html'))) {
  const page = fs.readFileSync(dir+'/out/'+file,'utf8')
  for (const match of page.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)) {
    if (match[1]) hashes.add("'sha256-"+crypto.createHash('sha256').update(match[1]).digest('base64')+"'")
  }
}
fs.writeFileSync(dir+'/out/.htaccess',`Options -Indexes
<IfModule mod_headers.c>
  Header always set Content-Security-Policy "default-src 'self'; script-src 'self' ${[...hashes].join(' ')}; style-src 'self' 'unsafe-inline'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'"
  Header always set X-Content-Type-Options "nosniff"
  Header always set Referrer-Policy "strict-origin-when-cross-origin"
  Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
</IfModule>
`)
console.log('Export: '+dir+'/out')
if(process.env.GITHUB_OUTPUT) fs.appendFileSync(process.env.GITHUB_OUTPUT,'folder='+dir+'/out/\n')
