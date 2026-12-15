SETUP rtsp://video.example.com/twister/video RTSP/2.0
CSeq: 1
User-Agent: PhonyClient/1.2
Transport: RTP/AVP/UDP;unicast;
           dest_addr="192.0.2.53:3058"/"192.0.2.53:3059",
           RTP/AVP/TCP;unicast;interleaved=0-1
Accept-Ranges: npt, smpte, clock

