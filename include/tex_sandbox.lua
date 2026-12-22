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
local orig_gzip_open = gzip and gzip.open
local orig_gzip_lines = gzip and gzip.lines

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

-- The gzip library of LuaTeX also opens files (and reads those that aren't compressed)
local function gzip_open(path, mode, ...)
	if tostring(mode or 'r'):match('[wa+]') then
		if not can_write(path) then return denied('write', path) end
	elseif not can_read(path) then
		return denied('read', path)
	end
	return orig_gzip_open(path, mode, ...)
end

local function gzip_lines(path, ...)
	if not can_read(path) then error('GregoBase: read denied') end
	return orig_gzip_lines(path, ...)
end

-- No commands, no native code, no symbolic links, no way to get the original functions back
local function forbidden() error('GregoBase: forbidden function') end

-- Original function -> its replacement, for the copies that the libraries keep (see below)
local replaced = {}
local function replace(lib, name, orig, new)
	if orig then replaced[orig] = new end
	if lib then lib[name] = new end
end
local function forbid(lib, names)
	for _, name in ipairs(names) do
		if lib and lib[name] then replace(lib, name, lib[name], forbidden) end
	end
end

replaced[orig_open] = io.open
replaced[orig_lines] = io.lines
replaced[orig_input] = io.input
replaced[orig_output] = io.output
replaced[orig_loadfile] = loadfile
replaced[orig_dofile] = dofile
replaced[orig_load] = load
replaced[orig_rename] = os.rename
replaced[orig_remove] = os.remove
replaced[orig_mkdir] = lfs.mkdir
replaced[orig_rmdir] = lfs.rmdir
replaced[orig_touch] = lfs.touch
if gzip then
	replace(gzip, 'open', orig_gzip_open, gzip_open)
	replace(gzip, 'lines', orig_gzip_lines, gzip_lines)
end
forbid(os, { 'execute', 'exec', 'spawn', 'setenv', 'kpsepopen' })
forbid(io, { 'popen' })
-- chdir: TeX itself writes its files (\openout...) relative to the current directory
forbid(lfs, { 'link', 'lock_dir', 'chdir' })
forbid(package, { 'loadlib' })
lfs.symlinkattributes = lfs.attributes
if package.searchers then
	package.searchers[3] = nil
	package.searchers[4] = nil
end
package.cpath = ''
forbid(lua, { 'setbytecode', 'getbytecode' })

-- The libraries loaded before this file (lualibs, luaotfload...) keep the original functions in local
-- variables: io.savedata of lualibs, for instance, would still write anywhere. Replace them there too,
-- in everything that can be reached from the registry (globals, loaded modules, callbacks).
do
	local getupvalue, setupvalue, getmetatable = debug.getupvalue, debug.setupvalue, debug.getmetatable
	local registry = debug.getregistry()
	forbid(debug, { 'getregistry', 'getupvalue', 'setupvalue', 'upvaluejoin', 'getlocal', 'setlocal' })
	-- Not in the replacements themselves, which need the original functions
	local seen = { [replaced] = true }
	for _, new in pairs(replaced) do seen[new] = true end
	local todo, n = { registry }, 1
	local function visit(v)
		local t = type(v)
		if (t == 'table' or t == 'function' or t == 'userdata') and not seen[v] then
			seen[v] = true
			n = n + 1
			todo[n] = v
		end
	end
	while n > 0 do
		local v = todo[n]
		todo[n] = nil
		n = n - 1
		if type(v) == 'function' then
			local i = 1
			while true do
				local name, value = getupvalue(v, i)
				if not name then break end
				if replaced[value] then setupvalue(v, i, replaced[value]) else visit(value) end
				i = i + 1
			end
		else
			if type(v) == 'table' then
				for key, value in next, v do
					if replaced[value] then rawset(v, key, replaced[value]) else visit(value) end
				end
			end
			visit(getmetatable(v))
		end
	end
end
debug = nil
package.loaded.debug = nil
if socket then socket = nil end
package.loaded.socket = nil
package.loaded['socket.core'] = nil
if ffi then ffi = nil end
package.loaded.ffi = nil
