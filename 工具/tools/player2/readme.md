# Web-page-player (Enhanced Version)

基于 [xyz66882/Web-page-player](https://github.com/xyz66882/Web-page-player) 修改的增强版网页播放器。


---

## 🛠️ 安装与使用

1.  **部署环境**：
    *   推荐部署在 PHP 环境下（以使用 `proxy.php` 代理功能）。
    *   建议优先使用 **HTTP** 协议访问，以获得对所有协议视频源的最佳兼容性。
2.  **开始播放**：
    在地址栏输入视频 URL 或 M3U8 链接，点击播放即可。

3.  **通过 URL 参数自动播放**：
    使用 `index.html?src=<视频地址>` 时，`src` 只需要编码一次（用 `encodeURIComponent` 生成即可）。`URLSearchParams` 和 `proxy.php` 都不会再对地址做二次解码，避免 `+`、`%25` 等字符被破坏。

4.  **HLS 格式识别**：
    不依赖 `.m3u8` 扩展名。播放器会先还原代理 URL 中的真实地址做特征判断；仍无法确定时，读取开头数据检查是否以 `#EXTM3U` 开头，以兼容 IPTV 常见的无扩展名直播地址。

5.  **代理说明**：
    开启代理后，所有请求由 `proxy.php` 在**服务器端**转发；未填写 SOCKS5 时即为服务器直连源站，需要确保服务器能访问该视频地址。
    - 代理自身的 curl 失败返回 502；源站返回的 HTTP 状态码（403/404/416 等）原样透传，响应正文为纯 ASCII 诊断信息。
    - 片段请求会透传 `Range`；若源站不支持 Range 而返回 416，`proxy.php` 会自动去掉 Range 重试一次。
    - 部分 IPTV 源的 token 会绑定客户端 IP（例如 `accountinfo` 参数里带 IP），这类源用服务器中转会被源站判为 403。此时必须填写出口 IP 匹配的 SOCKS5，或把 `proxy.php` 部署在与该 IP 同网络的机器上。


---

## 📂 项目结构
*   `index.html`: 播放器主界面及 UI 逻辑。
*   `main.js`: 核心功能逻辑。
*   `proxy.php`: 处理跨域请求与代理转发的后端脚本。
*   `style.css`:  UI 样式表。

---

## 🙏 鸣谢
*   原项目：[xyz66882/Web-page-player](https://github.com/xyz66882/Web-page-player)
*   以及所有开源解码组件等。

---

## ⚖️ 许可证
本项目基于 MIT 协议开源，请在遵循原作者版权说明的基础上进行使用。