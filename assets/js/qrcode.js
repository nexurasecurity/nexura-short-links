/**
 * Lightweight Local QR Code Generator (ISO/IEC 18004, Byte Mode, EC Level M, Versions 1-15)
 * Zero external dependencies — renders directly to HTML5 Canvas.
 */
(function (global) {
	'use strict';

	// GF(256) log / antilog tables with primitive polynomial 0x11D
	var EXP = new Array(512);
	var LOG = new Array(256);
	(function initGalois() {
		var x = 1;
		for (var i = 0; i < 255; i++) {
			EXP[i] = x;
			LOG[x] = i;
			x <<= 1;
			if (x & 0x100) {
				x ^= 0x11d;
			}
		}
		for (var j = 255; j < 512; j++) {
			EXP[j] = EXP[j - 255];
		}
	})();

	function gfMul(a, b) {
		if (a === 0 || b === 0) return 0;
		return EXP[LOG[a] + LOG[b]];
	}

	function rsGeneratorPoly(degree) {
		var poly = [1];
		for (var i = 0; i < degree; i++) {
			var next = new Array(poly.length + 1).fill(0);
			var factor = EXP[i];
			for (var j = 0; j < poly.length; j++) {
				next[j] ^= poly[j];
				next[j + 1] ^= gfMul(poly[j], factor);
			}
			poly = next;
		}
		return poly;
	}

	function rsEncode(data, ecLen) {
		var gen = rsGeneratorPoly(ecLen);
		var res = data.slice().concat(new Array(ecLen).fill(0));
		for (var i = 0; i < data.length; i++) {
			var coef = res[i];
			if (coef !== 0) {
				for (var j = 0; j < gen.length; j++) {
					res[i + j] ^= gfMul(gen[j], coef);
				}
			}
		}
		return res.slice(data.length);
	}

	// Version specs for EC Level M: [version, totalCodewords, ecPerBlock, blocksGroup1, dataPerBlock1, blocksGroup2, dataPerBlock2, alignmentCoords]
	var VERSIONS_M = [
		null,
		[1, 26, 10, 1, 16, 0, 0, []],
		[2, 44, 16, 1, 28, 0, 0, [6, 18]],
		[3, 70, 26, 1, 44, 0, 0, [6, 22]],
		[4, 100, 18, 2, 32, 0, 0, [6, 26]],
		[5, 134, 24, 2, 43, 0, 0, [6, 30]],
		[6, 172, 16, 4, 27, 0, 0, [6, 34]],
		[7, 196, 18, 4, 31, 0, 0, [6, 22, 38]],
		[8, 242, 22, 2, 38, 2, 39, [6, 24, 42]],
		[9, 292, 22, 3, 36, 2, 37, [6, 26, 46]],
		[10, 346, 26, 4, 43, 1, 44, [6, 28, 50]],
		[11, 404, 30, 1, 50, 4, 51, [6, 30, 54]],
		[12, 466, 22, 6, 36, 2, 37, [6, 32, 58]],
		[13, 532, 22, 8, 37, 1, 38, [6, 34, 62]],
		[14, 581, 24, 4, 40, 5, 41, [6, 26, 46, 66]],
		[15, 655, 24, 5, 41, 5, 42, [6, 26, 48, 70]]
	];

	function utf8Bytes(str) {
		if (typeof TextEncoder !== 'undefined') {
			return Array.from(new TextEncoder().encode(str));
		}
		var out = [];
		for (var i = 0; i < str.length; i++) {
			var c = str.charCodeAt(i);
			if (c < 0x80) out.push(c);
			else if (c < 0x800) {
				out.push(0xc0 | (c >> 6), 0x80 | (c & 0x3f));
			} else {
				out.push(0xe0 | (c >> 12), 0x80 | ((c >> 6) & 0x3f), 0x80 | (c & 0x3f));
			}
		}
		return out;
	}

	function selectVersion(byteLen) {
		for (var v = 1; v < VERSIONS_M.length; v++) {
			var spec = VERSIONS_M[v];
			var dataCodewords = spec[3] * spec[4] + spec[5] * spec[6];
			var headerBits = v <= 9 ? 12 : 20; // 4-bit mode + 8/16-bit length
			var capacityBytes = Math.floor((dataCodewords * 8 - headerBits) / 8);
			if (byteLen <= capacityBytes) {
				return v;
			}
		}
		throw new Error('Text is too long for a QR code.');
	}

	function buildCodewords(bytes, version) {
		var spec = VERSIONS_M[version];
		var ecPerBlock = spec[2];
		var g1Blocks = spec[3], g1Data = spec[4];
		var g2Blocks = spec[5], g2Data = spec[6];
		var totalData = g1Blocks * g1Data + g2Blocks * g2Data;

		var bits = [];
		function pushBits(val, len) {
			for (var i = len - 1; i >= 0; i--) {
				bits.push((val >> i) & 1);
			}
		}

		// Mode: Byte (0100)
		pushBits(4, 4);
		// Character count
		pushBits(bytes.length, version <= 9 ? 8 : 16);
		// Data bytes
		for (var i = 0; i < bytes.length; i++) {
			pushBits(bytes[i], 8);
		}
		// Terminator
		var maxBits = totalData * 8;
		var termLen = Math.min(4, maxBits - bits.length);
		pushBits(0, termLen);
		while (bits.length % 8 !== 0) bits.push(0);

		var codewords = [];
		for (var b = 0; b < bits.length; b += 8) {
			var byteVal = 0;
			for (var k = 0; k < 8; k++) byteVal = (byteVal << 1) | bits[b + k];
			codewords.push(byteVal);
		}
		var pad = [0xec, 0x11];
		var p = 0;
		while (codewords.length < totalData) {
			codewords.push(pad[p % 2]);
			p++;
		}

		// Split into blocks & compute EC
		var dataBlocks = [];
		var ecBlocks = [];
		var offset = 0;
		for (var b1 = 0; b1 < g1Blocks; b1++) {
			var blk1 = codewords.slice(offset, offset + g1Data);
			offset += g1Data;
			dataBlocks.push(blk1);
			ecBlocks.push(rsEncode(blk1, ecPerBlock));
		}
		for (var b2 = 0; b2 < g2Blocks; b2++) {
			var blk2 = codewords.slice(offset, offset + g2Data);
			offset += g2Data;
			dataBlocks.push(blk2);
			ecBlocks.push(rsEncode(blk2, ecPerBlock));
		}

		var finalWords = [];
		var maxDataLen = Math.max(g1Data, g2Data);
		for (var c = 0; c < maxDataLen; c++) {
			for (var bi = 0; bi < dataBlocks.length; bi++) {
				if (c < dataBlocks[bi].length) finalWords.push(dataBlocks[bi][c]);
			}
		}
		for (var e = 0; e < ecPerBlock; e++) {
			for (var bj = 0; bj < ecBlocks.length; bj++) {
				finalWords.push(ecBlocks[bj][e]);
			}
		}
		return finalWords;
	}

	function createMatrix(version) {
		var size = version * 4 + 17;
		var grid = [];
		var reserved = [];
		for (var i = 0; i < size; i++) {
			grid.push(new Array(size).fill(0));
			reserved.push(new Array(size).fill(false));
		}

		function setModule(r, c, val, isReserved) {
			if (r < 0 || r >= size || c < 0 || c >= size) return;
			grid[r][c] = val ? 1 : 0;
			if (isReserved) reserved[r][c] = true;
		}

		function placeFinder(top, left) {
			for (var r = -1; r <= 7; r++) {
				for (var c = -1; c <= 7; c++) {
					var rr = top + r, cc = left + c;
					if (rr < 0 || rr >= size || cc < 0 || cc >= size) continue;
					var inBox = r >= 0 && r <= 6 && c >= 0 && c <= 6;
					var onBorder = r === 0 || r === 6 || c === 0 || c === 6;
					var inCenter = r >= 2 && r <= 4 && c >= 2 && c <= 4;
					setModule(rr, cc, inBox && (onBorder || inCenter), true);
				}
			}
		}

		placeFinder(0, 0);
		placeFinder(0, size - 7);
		placeFinder(size - 7, 0);

		// Timing patterns
		for (var t = 8; t < size - 8; t++) {
			setModule(6, t, t % 2 === 0, true);
			setModule(t, 6, t % 2 === 0, true);
		}

		// Alignment patterns
		var coords = VERSIONS_M[version][7];
		for (var a = 0; a < coords.length; a++) {
			for (var b = 0; b < coords.length; b++) {
				var ar = coords[a], ac = coords[b];
				// Only the three finder corners have no alignment pattern; those on the timing lines must be drawn.
				var last = coords.length - 1;
				if ((a === 0 && b === 0) || (a === 0 && b === last) || (a === last && b === 0)) continue;
				for (var dr = -2; dr <= 2; dr++) {
					for (var dc = -2; dc <= 2; dc++) {
						var dark = Math.max(Math.abs(dr), Math.abs(dc)) !== 1;
						setModule(ar + dr, ac + dc, dark, true);
					}
				}
			}
		}

		// Reserve format info & dark module
		for (var f = 0; f < 9; f++) {
			if (f !== 6) {
				reserved[8][f] = true;
				reserved[f][8] = true;
			}
		}
		for (var f2 = 0; f2 < 8; f2++) {
			reserved[8][size - 1 - f2] = true;
			reserved[size - 1 - f2][8] = true;
		}
		setModule(size - 8, 8, 1, true);

		// Version info for >= 7
		if (version >= 7) {
			var vInfo = version << 12;
			var g = 0x1f25;
			for (var vb = 17; vb >= 12; vb--) {
				if ((vInfo >> vb) & 1) vInfo ^= g << (vb - 12);
			}
			var vBits = (version << 12) | vInfo;
			for (var vi = 0; vi < 18; vi++) {
				var bit = (vBits >> vi) & 1;
				var vr = Math.floor(vi / 3);
				var vc = (vi % 3) + size - 11;
				setModule(vr, vc, bit, true);
				setModule(vc, vr, bit, true);
			}
		}

		return { size: size, grid: grid, reserved: reserved };
	}

	function placeData(matrix, codewords) {
		var size = matrix.size;
		var bitIdx = 0;
		var totalBits = codewords.length * 8;
		var dir = -1;
		for (var col = size - 1; col > 0; col -= 2) {
			if (col === 6) col--;
			for (var i = 0; i < size; i++) {
				var r = dir === -1 ? size - 1 - i : i;
				for (var dc = 0; dc < 2; dc++) {
					var c = col - dc;
					if (!matrix.reserved[r][c]) {
						var bit = 0;
						if (bitIdx < totalBits) {
							bit = (codewords[bitIdx >> 3] >> (7 - (bitIdx & 7))) & 1;
							bitIdx++;
						}
						matrix.grid[r][c] = bit;
					}
				}
			}
			dir = -dir;
		}
	}

	function applyMaskAndFormat(matrix, maskId) {
		var size = matrix.size;
		var masked = matrix.grid.map(function (row) { return row.slice(); });

		for (var r = 0; r < size; r++) {
			for (var c = 0; c < size; c++) {
				if (matrix.reserved[r][c]) continue;
				var invert = false;
				if (maskId === 0) invert = (r + c) % 2 === 0;
				else if (maskId === 1) invert = r % 2 === 0;
				else if (maskId === 2) invert = c % 3 === 0;
				else if (maskId === 3) invert = (r + c) % 3 === 0;
				else if (maskId === 4) invert = (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0;
				else if (maskId === 5) invert = ((r * c) % 2 + (r * c) % 3) === 0;
				else if (maskId === 6) invert = (((r * c) % 2 + (r * c) % 3) % 2) === 0;
				else if (maskId === 7) invert = (((r + c) % 2 + (r * c) % 3) % 2) === 0;
				if (invert) masked[r][c] ^= 1;
			}
		}

		// EC Level M = 00, format bits = (00 << 3) | maskId
		var fmtData = maskId;
		var rem = fmtData << 10;
		var gp = 0x537;
		for (var b = 14; b >= 10; b--) {
			if ((rem >> b) & 1) rem ^= gp << (b - 10);
		}
		var fmtBits = ((fmtData << 10) | rem) ^ 0x5412;

		for (var i = 0; i < 15; i++) {
			var bit = (fmtBits >> i) & 1;
			// Copy around the top-left finder: down column 8, then along row 8.
			if (i < 6) masked[i][8] = bit;
			else if (i === 6) masked[7][8] = bit;
			else if (i === 7) masked[8][8] = bit;
			else if (i === 8) masked[8][7] = bit;
			else masked[8][14 - i] = bit;

			// Second copy: row 8 at the right edge, column 8 at the bottom edge.
			if (i < 8) masked[8][size - 1 - i] = bit;
			else masked[size - 15 + i][8] = bit;
		}
		return masked;
	}

	function penaltyScore(grid) {
		var n = grid.length;
		var score = 0;
		for (var r = 0; r < n; r++) {
			var runR = 1, runC = 1;
			for (var c = 1; c < n; c++) {
				if (grid[r][c] === grid[r][c - 1]) {
					runR++;
					if (runR === 5) score += 3;
					else if (runR > 5) score += 1;
				} else runR = 1;
				if (grid[c][r] === grid[c - 1][r]) {
					runC++;
					if (runC === 5) score += 3;
					else if (runC > 5) score += 1;
				} else runC = 1;
			}
		}
		for (var r2 = 0; r2 < n - 1; r2++) {
			for (var c2 = 0; c2 < n - 1; c2++) {
				var sum = grid[r2][c2] + grid[r2][c2 + 1] + grid[r2 + 1][c2] + grid[r2 + 1][c2 + 1];
				if (sum === 0 || sum === 4) score += 3;
			}
		}
		// Patterns that look like a finder (1011101 with four light modules on one side) confuse scanners.
		var finderLike = /(?=10111010000|00001011101)/g;
		var dark = 0;
		for (var i = 0; i < n; i++) {
			var row = '', col = '';
			for (var j = 0; j < n; j++) {
				row += grid[i][j];
				col += grid[j][i];
				dark += grid[i][j];
			}
			score += 40 * ((row.match(finderLike) || []).length + (col.match(finderLike) || []).length);
		}
		// Keep dark and light modules balanced.
		score += 10 * Math.floor(Math.abs(dark * 100 / (n * n) - 50) / 5);
		return score;
	}

	function generateMatrix(text) {
		var bytes = utf8Bytes(String(text));
		var version = selectVersion(bytes.length);
		var codewords = buildCodewords(bytes, version);
		var matrix = createMatrix(version);
		placeData(matrix, codewords);

		var bestGrid = null;
		var bestScore = Infinity;
		for (var m = 0; m < 8; m++) {
			var candidate = applyMaskAndFormat(matrix, m);
			var s = penaltyScore(candidate);
			if (s < bestScore) {
				bestScore = s;
				bestGrid = candidate;
			}
		}
		return bestGrid;
	}

	function drawToCanvas(canvas, text, sizePx) {
		var grid = generateMatrix(text);
		var n = grid.length;
		var quiet = 4;
		var totalModules = n + quiet * 2;
		var px = sizePx || 512;
		var scale = Math.max(2, Math.floor(px / totalModules));
		var finalSize = totalModules * scale;

		canvas.width = finalSize;
		canvas.height = finalSize;
		var ctx = canvas.getContext('2d');
		ctx.fillStyle = '#ffffff';
		ctx.fillRect(0, 0, finalSize, finalSize);
		ctx.fillStyle = '#0f172a';
		for (var r = 0; r < n; r++) {
			for (var c = 0; c < n; c++) {
				if (grid[r][c]) {
					ctx.fillRect((c + quiet) * scale, (r + quiet) * scale, scale, scale);
				}
			}
		}
	}

	global.NexuraQRCode = {
		drawToCanvas: drawToCanvas
	};
})(window);
