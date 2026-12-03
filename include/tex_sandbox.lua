-- Restrictions applied by chant_img.php before any user-supplied TeX/GABC is
-- typeset. Scores may contain arbitrary TeX (TeX elements, hymn verses, <v>
-- verbatim in GABC), and therefore \directlua: without these restrictions a
-- contributor could read wp-config.php, write a PHP file in the web root or run
-- commands on the server.
--
-- This is a defence in depth, not a perfect sandbox: running lualatex in an
-- isolated environment (see GB_TEX_WRAPPER in README.md) remains advisable.
--
-- The site root and the temporary directory are given by chant_img.php in the
-- environment variables GB_SANDBOX_SITE and GB_SANDBOX_TEMP.

local site = os.getenv('GB_SANDBOX_SITE')
local temp = os.getenv('GB_SANDBOX_TEMP')
if not site or site == '' or not temp or temp == '' then
	tex.error('GregoBase: sandbox not configured')
	os.exit(1)
end

local lfs = lfs
local currentdir = lfs.currentdir
local orig_open = io.open
local orig_lines = io.lines
local orig_input = io.input
local orig_output = io.output
local orig_loadfile = loadfile
local orig_dofile = dofile
local orig_load = load
local orig_rename = os.rename
local orig_remove = os.remove
local orig_mkdir = lfs.mkdir
local orig_rmdir = lfs.rmdir
local orig_touch = lfs.touch

-- Lexical normalisation of a path (absolute, without "." and ".." components)
local function normalize(path)
	path = tostring(path)
	if path:sub(1, 1) ~= '/' then
		path = currentdir() .. '/' .. path
	end
	local parts = {}
	for part in path:gmatch('[^/]+') do
		if part == '..' then
			table.remove(parts)
		elseif part ~= '.' then
			parts[#parts + 1] = part
		end
	end
	return '/' .. table.concat(parts, '/')
end

local function under(path, dir)
	return dir ~= nil and dir ~= '' and (path == dir or path:sub(1, #dir + 1) == dir .. '/')
end

local cache_dirs = {}
for _, var in ipairs({ 'TEXMFVAR', 'TEXMFCACHE', 'TEXMFSYSVAR' }) do
	local v = kpse.var_value(var)
	if v then
		for d in tostring(v):gmatch('[^:;]+') do
			if d:sub(1, 1) == '/' then cache_dirs[#cache_dirs + 1] = normalize(d) end
		end
	end
end
site = normalize(site)
temp = normalize(temp)

local function in_cache(p)
	for _, d in ipairs(cache_dirs) do
		if under(p, d) then return true end
	end
	return false
end

local function can_read(path)
	local p = normalize(path)
	return not under(p, site) or under(p, temp) or in_cache(p)
end

local function can_write(path)
	local p = normalize(path)
	if p:lower():match('%.ph[pt]') or p:lower():match('%.phar$') or p:match('/%.ht[^/]*$') then
		return false
	end
	return under(p, temp) or in_cache(p)
end

local function denied(what, path)
	texio.write_nl('term and log', 'GregoBase: ' .. what .. ' denied: ' .. tostring(path))
	return nil, 'permission denied'
end

io.open = function(path, mode)
	mode = mode or 'r'
	if mode:match('[wa+]') then
		if not can_write(path) then return denied('write', path) end
	elseif not can_read(path) then
		return denied('read', path)
	end
	return orig_open(path, mode)
end

io.lines = function(path, ...)
	if path ~= nil and not can_read(path) then error('GregoBase: read denied') end
	return orig_lines(path, ...)
end

io.input = function(f)
	if type(f) == 'string' and not can_read(f) then error('GregoBase: read denied') end
	return orig_input(f)
end

io.output = function(f)
	if type(f) == 'string' and not can_write(f) then error('GregoBase: write denied') end
	return orig_output(f)
end

loadfile = function(path, ...)
	if path ~= nil and not can_read(path) then return denied('read', path) end
	return orig_loadfile(path, ...)
end

dofile = function(path)
	if path ~= nil and not can_read(path) then error('GregoBase: read denied') end
	return orig_dofile(path)
end

-- No precompiled (binary) chunks: crafted bytecode can escape any Lua sandbox
load = function(chunk, name, mode, env)
	return orig_load(chunk, name, 't', env)
end

os.rename = function(a, b)
	if not can_write(a) or not can_write(b) then return denied('rename', a) end
	return orig_rename(a, b)
end

os.remove = function(path)
	if not can_write(path) then return denied('remove', path) end
	return orig_remove(path)
end

lfs.mkdir = function(path, ...)
	if not can_write(path) then return denied('mkdir', path) end
	return orig_mkdir(path, ...)
end

lfs.rmdir = function(path, ...)
	if not can_write(path) then return denied('rmdir', path) end
	return orig_rmdir(path, ...)
end

lfs.touch = function(path, ...)
	if not can_write(path) then return denied('touch', path) end
	return orig_touch(path, ...)
end

-- No commands, no native code, no symbolic links, no way to get the original functions back
local function forbidden() error('GregoBase: forbidden function') end
os.execute = forbidden
os.exec = forbidden
os.spawn = forbidden
os.setenv = forbidden
io.popen = forbidden
lfs.link = forbidden
lfs.chdir = forbidden -- TeX itself writes its files (\openout...) relative to the current directory
lfs.symlinkattributes = lfs.attributes
package.loadlib = forbidden
if package.searchers then
	package.searchers[3] = nil
	package.searchers[4] = nil
end
package.cpath = ''
debug = nil
package.loaded.debug = nil
if lua then
	lua.setbytecode = forbidden
	lua.getbytecode = forbidden
end
if socket then socket = nil end
package.loaded.socket = nil
package.loaded['socket.core'] = nil
if ffi then ffi = nil end
package.loaded.ffi = nil
