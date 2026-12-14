src/
├── Attributes/
│   ├── HeaderRule.php
│   ├── MessageContext.php
│   ├── MimeContext.php
│   ├── Protocol.php
│   ├── RFC.php
│   └── TransferEncoding.php
├── Encoding/
│   ├── Transfer/
│   │   ├── Base64Encoder.php
│   │   ├── Base64StreamDecoder.php
│   │   ├── DeflateEncoder.php
│   │   ├── DeflateStreamDecoder.php
│   │   ├── GzipEncoder.php
│   │   ├── GzipStreamDecoder.php
│   │   ├── IdentityEncoder.php
│   │   ├── IdentityStreamDecoder.php
│   │   ├── QPEncoder.php
│   │   ├── QPStreamDecoder.php
│   │   ├── TransferDecoderInterface.php
│   │   ├── TransferDecoderProvider.php
│   │   ├── TransferEncoderInterface.php
│   │   ├── TransferEncoderRegistry.php
│   │   ├── TransferEncodingRegistry.php
│   │   ├── UuEncoder.php
│   │   └── UuStreamDecoder.php
│   └── EncodingLayers.php
├── Exception/
│   ├── ParseException.php
│   └── WriteException.php
├── Model/
│   ├── Body.php
│   ├── BoundaryGenerator.php
│   ├── ContentDisposition.php
│   ├── ContentType.php
│   ├── CpimMessage.php
│   ├── HasContent.php
│   ├── Header.php
│   ├── HeaderBag.php
│   ├── HeaderValue.php
│   ├── HeaderValueTokenizer.php
│   ├── Message.php
│   ├── Parameter.php
│   ├── Part.php
│   └── StartLine.php
├── Parser/
│   ├── Stream/
│   │   ├── ChunkedStream.php
│   │   ├── DelimitedBody.php
│   │   ├── LengthLimitedStream.php
│   │   ├── MemoryStream.php
│   │   ├── MultipartStream.php
│   │   ├── ReadsLinesFromBlocks.php
│   │   ├── ResourceStream.php
│   │   ├── StreamInterface.php
│   │   └── StreamReader.php
│   ├── EmbeddedMessageParser.php
│   ├── HeaderParser.php
│   ├── HeaderParserInterface.php
│   ├── MessageParserInterface.php
│   ├── MessageStreamParser.php
│   ├── MimeParser.php
│   ├── MsrpFraming.php
│   ├── ParserFactory.php
│   ├── SipCompactForms.php
│   ├── StartLineParser.php
│   └── StartLineParserInterface.php
├── Wire/
│   ├── Header/
│   │   ├── Charset.php
│   │   ├── EncodedWordDecoder.php
│   │   ├── EncodedWordEncoder.php
│   │   ├── HeaderCodec.php
│   │   ├── RawHeaderBlock.php
│   │   └── RawHeaderLine.php
│   ├── Message/
│   │   └── RawMessage.php
│   └── Line.php
├── Writer/
│   ├── HeaderWriter.php
│   ├── MessageWriter.php
│   ├── MultipartWriter.php
│   └── WrittenEntity.php
└── UniversalMime.php
