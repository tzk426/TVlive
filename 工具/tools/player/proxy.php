<?php
/**
 * SOCKS5代理视频流转发脚本 - 支持音视频分离M3U8
 */

// 完全禁用输出缓冲
while (ob_get_level()) ob_end_clean();
ob_implicit_flush(true);

// 禁止错误输出
error_reporting(0);
ini_set('display_errors', 0);

// 配置常量
define('CURL_TIMEOUT', 20);
define('CURL_MAX_REDIRS', 10);
//define('USER_AGENT', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
define('USER_AGENT', 'okhttp/3.15');


// ======================== 参数解析 ========================
$action = isset($_GET['action']) ? $_GET['action'] : 'stream';
$url = isset($_GET['url']) ? $_GET['url'] : '';
$proxyHost = isset($_GET['proxy_host']) ? $_GET['proxy_host'] : '';
$proxyPort = isset($_GET['proxy_port']) ? $_GET['proxy_port'] : '';
$proxyUser = isset($_GET['proxy_user']) ? $_GET['proxy_user'] : '';
$proxyPass = isset($_GET['proxy_pass']) ? $_GET['proxy_pass'] : '';

// 获取脚本URL
$script_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
              . $_SERVER['HTTP_HOST']
              . $_SERVER['SCRIPT_NAME'];
// ======================== Bing每日图片接口 ========================
if ($action === 'bing') {
    $bingUrl = 'https://www.bing.com/HPImageArchive.aspx?format=js&idx=0&n=1&mkt=zh-CN';
    
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $bingUrl,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_USERAGENT => USER_AGENT,
    ]);
    
    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error || $response === false) {
        // 失败时使用固定的备选图片
        $fallbackUrl = 'https://bing.com/th?id=OHR.Default_ZH-CN1920x1080.jpg';
        header('Location: ' . $fallbackUrl);
        exit;
    }
    
    $data = json_decode($response, true);
    if ($data && isset($data['images'][0]['url'])) {
        $imageUrl = 'https://www.bing.com' . $data['images'][0]['url'];
        header('Location: ' . $imageUrl);
    } else {
        $fallbackUrl = 'https://bing.com/th?id=OHR.Default_ZH-CN1920x1080.jpg';
        header('Location: ' . $fallbackUrl);
    }
    exit;
}
// ======================== 测试接口 ========================
if ($action === 'test') {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    
    if (!$data) {
        echo json_encode(['success' => false, 'error' => '无效的请求数据']);
        exit;
    }
    
    $proxy = isset($data['proxy']) ? $data['proxy'] : [];
    $testUrl = isset($data['testUrl']) ? $data['testUrl'] : 'https://httpbin.org/ip';
    
    $testProxyHost = isset($proxy['host']) ? $proxy['host'] : '';
    $testProxyPort = isset($proxy['port']) ? $proxy['port'] : '';
    $testProxyUser = isset($proxy['user']) ? $proxy['user'] : '';
    $testProxyPass = isset($proxy['pass']) ? $proxy['pass'] : '';
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $testUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_USERAGENT, USER_AGENT);
    
    if (!empty($testProxyHost) && !empty($testProxyPort)) {
        $proxyAddr = $testProxyHost . ':' . $testProxyPort;
        curl_setopt($ch, CURLOPT_PROXY, $proxyAddr);
        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5_HOSTNAME);
        if (!empty($testProxyUser)) {
            curl_setopt($ch, CURLOPT_PROXYUSERPWD, $testProxyUser . ':' . $testProxyPass);
        }
    }
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error) {
        echo json_encode(['success' => false, 'error' => $error]);
    } else {
        $data = json_decode($response, true);
        echo json_encode([
            'success' => true,
            'ip' => isset($data['origin']) ? $data['origin'] : 'unknown',
            'httpCode' => $httpCode
        ]);
    }
    exit;
}

// ======================== 片段请求处理 ========================
if ($action === 'segment') {
    $rangeHeader = isset($_SERVER['HTTP_RANGE']) ? $_SERVER['HTTP_RANGE'] : '';

    // 通用转发：记录源站响应头，便于原样透传
    $fetchSegment = function ($range) use ($url, $proxyHost, $proxyPort, $proxyUser, $proxyPass) {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => CURL_MAX_REDIRS,
            CURLOPT_TIMEOUT => CURL_TIMEOUT,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT => USER_AGENT,
        ]);

        if (!empty($proxyHost) && !empty($proxyPort)) {
            curl_setopt($ch, CURLOPT_PROXY, $proxyHost . ':' . $proxyPort);
            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5_HOSTNAME);
            if (!empty($proxyUser)) {
                curl_setopt($ch, CURLOPT_PROXYUSERPWD, $proxyUser . ':' . $proxyPass);
            }
        }

        if ($range !== '') {
            curl_setopt($ch, CURLOPT_RANGE, $range);
        }

        $respHeaders = [];
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($curl, $header) use (&$respHeaders) {
            $len = strlen($header);
            $parts = explode(':', trim($header), 2);
            if (count($parts) !== 2) return $len;
            $name = strtolower(trim($parts[0]));
            $keep = ['content-type', 'content-range', 'accept-ranges', 'cache-control', 'etag', 'last-modified'];
            if (in_array($name, $keep, true)) {
                $respHeaders[$name] = trim($parts[1]);
            }
            return $len;
        });

        $data = curl_exec($ch);
        $result = [
            'data' => $data,
            'http_code' => curl_getinfo($ch, CURLINFO_HTTP_CODE),
            'error' => curl_error($ch),
            'headers' => $respHeaders,
        ];
        curl_close($ch);
        return $result;
    };

    $result = $fetchSegment($rangeHeader);
    // 直播 TS 分片通常不支持 Range，源站回 416 时去掉 Range 重试一次
    if ($rangeHeader !== '' && $result['http_code'] == 416 && $result['error'] === '') {
        $result = $fetchSegment('');
    }

    $data = $result['data'];
    $http_code = $result['http_code'];
    $error = $result['error'];
    $respHeaders = $result['headers'];

    if ($error !== '' || $data === false) {
        http_response_code(502);
        header('Content-Type: text/plain; charset=utf-8');
        $reason = $error !== '' ? $error : 'curl returned false';
        error_log('proxy.php segment failed: ' . $reason . ' | ' . $url);
        echo "Segment fetch failed: " . $reason . "\nRequest URL: " . $url;
        exit;
    }

    if ($http_code >= 400) {
        // 源站错误原样透传，不再统一伪装成 502
        http_response_code($http_code);
        header('Content-Type: text/plain; charset=utf-8');
        error_log('proxy.php segment upstream HTTP ' . $http_code . ' | ' . $url);
        echo "Segment fetch failed: HTTP " . $http_code . "\nRequest URL: " . $url;
        exit;
    }

    http_response_code($http_code == 206 ? 206 : 200);
    $contentType = isset($respHeaders['content-type']) ? $respHeaders['content-type'] : 'video/MP2T';
    header('Content-Type: ' . $contentType);
    header('Content-Length: ' . strlen($data));
    if ($http_code == 206 && isset($respHeaders['content-range'])) {
        header('Content-Range: ' . $respHeaders['content-range']);
    }
    header('Accept-Ranges: ' . (isset($respHeaders['accept-ranges']) ? $respHeaders['accept-ranges'] : 'bytes'));
    header('Cache-Control: ' . (isset($respHeaders['cache-control']) ? $respHeaders['cache-control'] : 'no-cache'));
    if (isset($respHeaders['etag'])) header('ETag: ' . $respHeaders['etag']);
    if (isset($respHeaders['last-modified'])) header('Last-Modified: ' . $respHeaders['last-modified']);
    header('Access-Control-Allow-Origin: *');
    echo $data;
    exit;
}

// ======================== 流请求处理（M3U8） ========================
if ($action === 'stream' && !empty($url)) {
    // $_GET 参数已由 PHP 解码一次，不能再 urldecode：
    // 否则 '+' 会变成空格、'%25' 会变成孤立的 '%'，curl 会报
    // "URL rejected: Malformed input to a URL function"
    $decodedUrl = trim($url);
    $decodedUrl = preg_replace('/[\r\n\t]/', '', $decodedUrl);
    // 兼容外部直接传入未编码空格的调用方
    $decodedUrl = str_replace(' ', '%20', $decodedUrl);
    
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $decodedUrl,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => CURL_MAX_REDIRS,
        CURLOPT_TIMEOUT => CURL_TIMEOUT,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_USERAGENT => USER_AGENT,
    ]);
    
    if (!empty($proxyHost) && !empty($proxyPort)) {
        curl_setopt($ch, CURLOPT_PROXY, $proxyHost . ':' . $proxyPort);
        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5_HOSTNAME);
        if (!empty($proxyUser)) {
            curl_setopt($ch, CURLOPT_PROXYUSERPWD, $proxyUser . ':' . $proxyPass);
        }
    }
    
    $content = curl_exec($ch);
    $final_url = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error !== '' || $content === false) {
        http_response_code(502);
        header('Content-Type: text/plain; charset=utf-8');
        $reason = $error !== '' ? $error : 'curl returned false';
        error_log('proxy.php stream failed: ' . $reason . ' | ' . $decodedUrl);
        echo "Stream fetch failed: " . $reason
            . "\nRequest URL: " . $decodedUrl
            . "\nFinal URL: " . $final_url;
        exit;
    }

    if ($http_code >= 400) {
        // 源站错误原样透传，代理自身故障才用 502
        http_response_code($http_code);
        header('Content-Type: text/plain; charset=utf-8');
        error_log('proxy.php stream upstream HTTP ' . $http_code . ' | ' . $decodedUrl);
        echo "Stream fetch failed: HTTP " . $http_code
            . "\nRequest URL: " . $decodedUrl
            . "\nFinal URL: " . $final_url;
        exit;
    }
    
    $is_m3u8 = (stripos($content, '#EXTM3U') !== false);
    
    if ($is_m3u8) {
        $new_content = rewrite_m3u8($content, $final_url, $proxyHost, $proxyPort, $proxyUser, $proxyPass, $script_url);
        header('Content-Type: application/vnd.apple.mpegurl');
        header('Content-Length: ' . strlen($new_content));
        header('Cache-Control: no-cache, must-revalidate');
        header('Access-Control-Allow-Origin: *');
        echo $new_content;
    } else {
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . strlen($content));
        header('Access-Control-Allow-Origin: *');
        echo $content;
    }
    exit;
}

// 默认返回帮助信息
header('Content-Type: text/html; charset=utf-8');
echo '<h1>视频代理服务</h1>';
echo '<p>使用方式: proxy.php?action=stream&url=视频地址&proxy_host=IP&proxy_port=端口</p>';

// ======================== 辅助函数 ========================

function absolute_url($path, $base_url) {
    if (preg_match('/^https?:\/\//i', $path)) {
        return $path;
    }
    
    $base_parts = parse_url($base_url);
    if (!$base_parts) return $path;
    
    $scheme = isset($base_parts['scheme']) ? $base_parts['scheme'] : 'http';
    $host = isset($base_parts['host']) ? $base_parts['host'] : '';
    $port = isset($base_parts['port']) ? ':' . $base_parts['port'] : '';
    $path_part = isset($base_parts['path']) ? $base_parts['path'] : '';
    
    if (strlen($path) > 0 && $path[0] === '/') {
        return "{$scheme}://{$host}{$port}{$path}";
    }
    
    if (strrpos($path_part, '/') !== false) {
        $base_dir = substr($path_part, 0, strrpos($path_part, '/') + 1);
    } else {
        $base_dir = '/';
    }
    
    return "{$scheme}://{$host}{$port}{$base_dir}{$path}";
}

function build_proxy_url($target_url, $proxyHost, $proxyPort, $proxyUser, $proxyPass, $action, $script_url) {
    $params = http_build_query([
        'action' => $action,
        'url' => $target_url,
        'proxy_host' => $proxyHost,
        'proxy_port' => $proxyPort,
        'proxy_user' => $proxyUser,
        'proxy_pass' => $proxyPass
    ]);
    return $script_url . '?' . $params;
}

function rewrite_m3u8($content, $base_url, $proxyHost, $proxyPort, $proxyUser, $proxyPass, $script_url) {
    $lines = explode("\n", $content);
    $new_lines = [];
    
    foreach ($lines as $line) {
        $line = rtrim($line, "\r");
        $trimmed = trim($line);
        
        if ($trimmed === '') {
            $new_lines[] = $line;
            continue;
        }
        
        // 注释行
        if ($trimmed[0] === '#') {
            // 处理 #EXT-X-KEY 标签
            if (stripos($trimmed, '#EXT-X-KEY:') === 0 && preg_match('/URI="([^"]+)"/i', $trimmed, $matches)) {
                $absoluteUri = absolute_url($matches[1], $base_url);
                $proxyUrl = build_proxy_url($absoluteUri, $proxyHost, $proxyPort, $proxyUser, $proxyPass, 'segment', $script_url);
                $new_line = str_replace($matches[0], 'URI="' . $proxyUrl . '"', $trimmed);
                $new_lines[] = $new_line;
            }
            // 处理 #EXT-X-MEDIA 标签中的URI（音频/字幕轨道）
            elseif (stripos($trimmed, '#EXT-X-MEDIA:') === 0 && preg_match('/URI="([^"]+)"/i', $trimmed, $matches)) {
                $absoluteUri = absolute_url($matches[1], $base_url);
                $proxyUrl = build_proxy_url($absoluteUri, $proxyHost, $proxyPort, $proxyUser, $proxyPass, 'stream', $script_url);
                $new_line = str_replace($matches[0], 'URI="' . $proxyUrl . '"', $trimmed);
                $new_lines[] = $new_line;
            }
            // 处理 #EXT-X-MAP 标签中的URI
            elseif (stripos($trimmed, '#EXT-X-MAP:') === 0 && preg_match('/URI="([^"]+)"/i', $trimmed, $matches)) {
                $absoluteUri = absolute_url($matches[1], $base_url);
                $proxyUrl = build_proxy_url($absoluteUri, $proxyHost, $proxyPort, $proxyUser, $proxyPass, 'segment', $script_url);
                $new_line = str_replace($matches[0], 'URI="' . $proxyUrl . '"', $trimmed);
                $new_lines[] = $new_line;
            }
            // 其他标签原样保留
            else {
                $new_lines[] = $line;
            }
            continue;
        }
        
        // 片段URL
        $absolute = absolute_url($trimmed, $base_url);
        if (preg_match('/\.m3u8($|\?)/i', $absolute)) {
            $proxy_url = build_proxy_url($absolute, $proxyHost, $proxyPort, $proxyUser, $proxyPass, 'stream', $script_url);
        } else {
            $proxy_url = build_proxy_url($absolute, $proxyHost, $proxyPort, $proxyUser, $proxyPass, 'segment', $script_url);
        }
        $new_lines[] = $proxy_url;
    }
    
    return implode("\n", $new_lines);
}
?>