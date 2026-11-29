<?php
/**
 * Đọc thông tin file APK: package, versionCode, versionName.
 * Giải mã AndroidManifest.xml dạng nhị phân (AXML) ngay trên PHP, không cần công cụ ngoài.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PLU_Apk {

	const ATTR_VERSION_CODE = 0x0101021b;
	const ATTR_VERSION_NAME = 0x0101021c;
	const ATTR_MIN_SDK      = 0x0101020c;

	/**
	 * @return array|WP_Error [ package, version_code, version_name, min_sdk, size, sha256 ]
	 */
	public static function read( $path ) {
		if ( ! is_readable( $path ) ) {
			return new WP_Error( 'plu_apk', 'Không đọc được file.' );
		}
		$fh  = fopen( $path, 'rb' );
		$sig = $fh ? fread( $fh, 2 ) : '';
		if ( $fh ) {
			fclose( $fh );
		}
		if ( 'PK' !== $sig ) {
			return new WP_Error( 'plu_apk', 'File không phải APK.' );
		}
		$xml = self::zip_entry( $path, 'AndroidManifest.xml' );
		if ( ! is_string( $xml ) || strlen( $xml ) < 8 ) {
			return new WP_Error( 'plu_apk', 'APK không có AndroidManifest.xml.' );
		}
		$info = self::parse_manifest( $xml );
		if ( empty( $info['package'] ) || empty( $info['version_code'] ) ) {
			return new WP_Error( 'plu_apk', 'Không đọc được package hoặc versionCode.' );
		}
		$info['size']   = (int) filesize( $path );
		$info['sha256'] = (string) hash_file( 'sha256', $path );
		return $info;
	}

	/* ------------------------------------------------------------------ */
	/* ZIP                                                                 */
	/* ------------------------------------------------------------------ */

	public static function zip_entry( $path, $name ) {
		if ( class_exists( 'ZipArchive' ) ) {
			$z = new ZipArchive();
			if ( true === $z->open( $path ) ) {
				$data = $z->getFromName( $name );
				$z->close();
				if ( false !== $data ) {
					return $data;
				}
			}
		}
		return self::zip_entry_raw( $path, $name );
	}

	/** Đọc ZIP thủ công khi hosting không có ZipArchive. */
	private static function zip_entry_raw( $path, $name ) {
		$fh = fopen( $path, 'rb' );
		if ( ! $fh ) {
			return null;
		}
		$size = filesize( $path );
		$tail = min( $size, 65557 );
		fseek( $fh, $size - $tail );
		$buf = fread( $fh, $tail );
		$pos = strrpos( $buf, "PK\x05\x06" );
		if ( false === $pos ) {
			fclose( $fh );
			return null;
		}
		$eocd     = unpack( 'vdisk/vcd_disk/ventries_disk/ventries/Vcd_size/Vcd_offset', substr( $buf, $pos + 4, 16 ) );
		$cd_off   = $eocd['cd_offset'];
		fseek( $fh, $cd_off );
		$cd  = fread( $fh, $eocd['cd_size'] );
		$off = 0;
		$out = null;
		for ( $i = 0; $i < $eocd['entries'] && $off + 46 <= strlen( $cd ); $i++ ) {
			if ( "PK\x01\x02" !== substr( $cd, $off, 4 ) ) {
				break;
			}
			$h     = unpack( 'vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/vdisk/viattr/Veattr/Vlocal', substr( $cd, $off + 4, 42 ) );
			$fname = substr( $cd, $off + 46, $h['nlen'] );
			$off  += 46 + $h['nlen'] + $h['elen'] + $h['clen'];
			if ( $fname !== $name ) {
				continue;
			}
			fseek( $fh, $h['local'] );
			$lh = fread( $fh, 30 );
			if ( "PK\x03\x04" !== substr( $lh, 0, 4 ) ) {
				break;
			}
			$l = unpack( 'vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen', substr( $lh, 4, 26 ) );
			fseek( $fh, $h['local'] + 30 + $l['nlen'] + $l['elen'] );
			$raw = $h['csize'] > 0 ? fread( $fh, $h['csize'] ) : '';
			if ( 0 === $h['method'] ) {
				$out = $raw;
			} elseif ( 8 === $h['method'] && function_exists( 'gzinflate' ) ) {
				$d   = @gzinflate( $raw ); // phpcs:ignore
				$out = false === $d ? null : $d;
			}
			break;
		}
		fclose( $fh );
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* AXML                                                                */
	/* ------------------------------------------------------------------ */

	private static function u16( $b, $o ) {
		$v = unpack( 'v', substr( $b, $o, 2 ) );
		return $v ? $v[1] : 0;
	}

	private static function u32( $b, $o ) {
		$v = unpack( 'V', substr( $b, $o, 4 ) );
		return $v ? ( $v[1] & 0xFFFFFFFF ) : 0;
	}

	private static function strings( $b, $start ) {
		$count  = self::u32( $b, $start + 8 );
		$flags  = self::u32( $b, $start + 16 );
		$sstart = self::u32( $b, $start + 20 );
		$hsize  = self::u16( $b, $start + 2 );
		$utf8   = ( $flags & 0x100 ) !== 0;
		$out    = array();
		$count  = min( $count, 200000 );
		for ( $i = 0; $i < $count; $i++ ) {
			$p = $start + $sstart + self::u32( $b, $start + $hsize + $i * 4 );
			if ( $utf8 ) {
				$n = ord( $b[ $p ] ?? "\0" );
				$p += ( $n & 0x80 ) ? 2 : 1;
				$n = ord( $b[ $p ] ?? "\0" );
				if ( $n & 0x80 ) {
					$n = ( ( $n & 0x7F ) << 8 ) | ord( $b[ $p + 1 ] ?? "\0" );
					$p += 2;
				} else {
					$p += 1;
				}
				$out[] = substr( $b, $p, $n );
			} else {
				$n = self::u16( $b, $p );
				$p += 2;
				if ( $n & 0x8000 ) {
					$n = ( ( $n & 0x7FFF ) << 16 ) | self::u16( $b, $p );
					$p += 2;
				}
				$raw   = substr( $b, $p, $n * 2 );
				$out[] = function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $raw, 'UTF-8', 'UTF-16LE' ) : preg_replace( '/\x00/', '', $raw );
			}
		}
		return $out;
	}

	public static function parse_manifest( $b ) {
		$len  = strlen( $b );
		$strs = array();
		$res  = array();
		$info = array( 'package' => '', 'version_code' => 0, 'version_name' => '', 'min_sdk' => 0 );
		$o    = self::u16( $b, 2 ); // bỏ qua header của file
		$done = 0;
		while ( $o + 8 <= $len && $done < 2 ) {
			$type  = self::u16( $b, $o );
			$hsize = self::u16( $b, $o + 2 );
			$size  = self::u32( $b, $o + 4 );
			if ( $size < 8 ) {
				break;
			}
			if ( 0x0001 === $type ) {
				$strs = self::strings( $b, $o );
			} elseif ( 0x0180 === $type ) {
				$n = ( $size - $hsize ) / 4;
				for ( $i = 0; $i < $n; $i++ ) {
					$res[] = self::u32( $b, $o + $hsize + $i * 4 );
				}
			} elseif ( 0x0102 === $type ) {
				$name   = $strs[ self::u32( $b, $o + 20 ) ] ?? '';
				$astart = self::u16( $b, $o + 24 );
				$asize  = self::u16( $b, $o + 26 );
				$acount = self::u16( $b, $o + 28 );
				$base   = $o + 16 + $astart;
				if ( 'manifest' === $name || 'uses-sdk' === $name ) {
					for ( $i = 0; $i < $acount; $i++ ) {
						$a     = $base + $i * $asize;
						$ni    = self::u32( $b, $a + 4 );
						$an    = $strs[ $ni ] ?? '';
						$rid   = $res[ $ni ] ?? 0;
						$raw   = self::u32( $b, $a + 8 );
						$dtype = ord( $b[ $a + 15 ] ?? "\0" );
						$data  = self::u32( $b, $a + 16 );
						$sval  = ( 0xFFFFFFFF !== $raw && isset( $strs[ $raw ] ) ) ? $strs[ $raw ] : ( 0x03 === $dtype && isset( $strs[ $data ] ) ? $strs[ $data ] : '' );
						if ( 'manifest' === $name ) {
							if ( 'package' === $an ) {
								$info['package'] = $sval;
							} elseif ( self::ATTR_VERSION_CODE === $rid || 'versionCode' === $an ) {
								$info['version_code'] = ( $dtype >= 0x10 && $dtype <= 0x1f ) ? $data : (int) $sval;
							} elseif ( self::ATTR_VERSION_NAME === $rid || 'versionName' === $an ) {
								$info['version_name'] = '' !== $sval ? $sval : ( ( $dtype >= 0x10 && $dtype <= 0x1f ) ? (string) $data : '' );
							}
						} elseif ( self::ATTR_MIN_SDK === $rid || 'minSdkVersion' === $an ) {
							$info['min_sdk'] = ( $dtype >= 0x10 && $dtype <= 0x1f ) ? $data : (int) $sval;
						}
					}
					$done++;
				}
			}
			$o += $size;
		}
		return $info;
	}
}
