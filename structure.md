src/
├── Attributes/
│   ├── HeaderRule.php
│   ├── MessageContext.php
│   ├── MimeContext.php
│   ├── Protocol.php
│   ├── RFC.php
│   └── TransferEncoding.php
├── Email/
│   ├── Address.php
│   ├── AddressGroup.php
│   ├── AddressList.php
│   ├── AddressListParser.php
│   ├── AttachedFile.php
│   ├── Email.php
│   └── MediaTypeGuesser.php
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
│   ├── InvalidAddressException.php
│   ├── ParseException.php
│   ├── SecurityException.php
│   └── WriteException.php
├── Http/
│   ├── Compression/
│   │   ├── ByteCursor.php
│   │   ├── DynamicTable.php
│   │   ├── FieldList.php
│   │   ├── HpackDecoder.php
│   │   ├── HpackEncoder.php
│   │   ├── HpackStaticTable.php
│   │   ├── HuffmanCode.php
│   │   ├── PrimitiveEncoder.php
│   │   ├── QpackDecoder.php
│   │   ├── QpackEncoder.php
│   │   ├── QpackStaticTable.php
│   │   ├── StaticLookup.php
│   │   └── TruncatedDataException.php
│   ├── Http2Frame.php
│   ├── Http2Reader.php
│   ├── Http2Writer.php
│   ├── Http3Frame.php
│   ├── Http3Reader.php
│   ├── Http3Writer.php
│   ├── HttpExchange.php
│   ├── HttpFields.php
│   ├── OutgoingMessage.php
│   ├── QuicInteger.php
│   └── ReceivedMessage.php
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
│   │   ├── BuffersReads.php
│   │   ├── ChunkedStream.php
│   │   ├── DelimitedBody.php
│   │   ├── LengthLimitedStream.php
│   │   ├── MemoryStream.php
│   │   ├── MultipartStream.php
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
├── Reassembly/
│   ├── MsrpAssembly.php
│   ├── MsrpByteRange.php
│   ├── MsrpChunker.php
│   ├── MsrpReassembler.php
│   └── PartialReassembler.php
├── Security/
│   ├── Dkim/
│   │   ├── Canonicalization.php
│   │   ├── DkimPublicKey.php
│   │   ├── DkimRejection.php
│   │   ├── DkimResult.php
│   │   ├── DkimSignature.php
│   │   ├── DkimStatus.php
│   │   ├── SignedEmail.php
│   │   ├── SystemTxtRecordResolver.php
│   │   ├── TagList.php
│   │   └── TxtRecordResolver.php
│   ├── DkimSigner.php
│   ├── DkimVerifier.php
│   ├── GpgCommand.php
│   ├── GpgResult.php
│   ├── OpenedContent.php
│   ├── OpensslFailure.php
│   ├── PgpEncrypter.php
│   ├── PgpReader.php
│   ├── PgpSigner.php
│   ├── SignableContent.php
│   ├── SignedParts.php
│   ├── SmimeEncrypter.php
│   ├── SmimeReader.php
│   ├── SmimeSigner.php
│   └── TemporaryFile.php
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
├── .gitkeep
└── UniversalMime.php
